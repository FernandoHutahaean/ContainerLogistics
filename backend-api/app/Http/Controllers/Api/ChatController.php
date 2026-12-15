<?php

namespace App\Http\Controllers\Api;

use App\Events\ChatMessageSent;
use App\Http\Controllers\Controller;
use App\Models\ChatConversation;
use App\Models\ChatMessage;
use App\Models\DeliveryOrder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class ChatController extends Controller
{
    // --- DRIVER ENDPOINTS ---

    public function driverMessages(Request $request)
    {
        $driver = $request->user()->driver;
        $activeDo = DeliveryOrder::query()
            ->where('driver_id', $driver->id)
            ->whereIn('status_mobile', ['dalam_perjalanan', 'siap_berangkat'])
            ->with('unit')
            ->orderByDesc('id')
            ->first();

        $conversation = ChatConversation::query()->firstOrCreate(
            ['driver_id' => $driver->id],
            ['delivery_order_id' => $activeDo?->id, 'last_message_at' => now()],
        );
        if ($activeDo && $conversation->delivery_order_id !== $activeDo->id) {
            $conversation->update(['delivery_order_id' => $activeDo->id]);
        }

        $messages = $conversation->messages()
            ->with('sender')
            ->orderBy('id')
            ->limit(100)
            ->get();

        $unreadCount = $conversation->messages()
            ->where('sender_role', '!=', 'driver')
            ->whereNull('read_at')
            ->count();

        return response()->json([
            'status' => 'success',
            'data' => [
                'conversation_id' => $conversation->id,
                'unread_count' => $unreadCount,
                'active_order' => $activeDo ? [
                    'id' => $activeDo->id,
                    'nomor_do' => $activeDo->nomor_do ?: $activeDo->number,
                    'plate_number' => $activeDo->unit?->nomor_polisi ?: $activeDo->unit?->license_plate,
                ] : null,
                'messages' => $messages->map(fn (ChatMessage $m) => $this->presentMessage($m, $driver->id))->values(),
            ],
        ]);
    }

    public function driverSendMessage(Request $request)
    {
        $input = $request->validate([
            'message_type' => ['nullable', 'string', 'in:text,image,location,checkpoint_card'],
            'body' => ['nullable', 'string', 'max:2000'],
            'attachment' => ['nullable', 'image', 'mimes:jpg,jpeg,png', 'max:5120'],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png', 'max:5120'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'metadata_json' => ['nullable', 'array'],
        ]);

        $driver = $request->user()->driver;
        $activeDo = DeliveryOrder::query()
            ->where('driver_id', $driver->id)
            ->whereIn('status_mobile', ['dalam_perjalanan', 'siap_berangkat'])
            ->orderByDesc('id')
            ->first();

        $conversation = ChatConversation::query()->firstOrCreate(
            ['driver_id' => $driver->id],
            ['delivery_order_id' => $activeDo?->id, 'last_message_at' => now()],
        );

        $file = $request->file('attachment') ?: $request->file('photo');
        $attachmentPath = $file ? $file->store('chat-attachments/'.$conversation->id, 'public') : null;
        $type = $input['message_type'] ?? ($attachmentPath ? 'image' : 'text');
        $metadata = is_array($input['metadata_json'] ?? null) ? $input['metadata_json'] : [];
        if (isset($input['latitude'], $input['longitude'])) {
            $metadata['latitude'] = (float) $input['latitude'];
            $metadata['longitude'] = (float) $input['longitude'];
        }

        $message = ChatMessage::create([
            'conversation_id' => $conversation->id,
            'sender_user_id' => $request->user()->id,
            'sender_role' => 'driver',
            'message_type' => $type,
            'body' => trim((string) ($input['body'] ?? '')),
            'attachment_path' => $attachmentPath,
            'metadata_json' => $metadata ?: null,
        ]);

        $conversation->update([
            'delivery_order_id' => $activeDo?->id ?: $conversation->delivery_order_id,
            'last_message_at' => $message->created_at,
        ]);

        $presented = $this->presentMessage($message->load('sender'), $driver->id);
        $this->broadcastSafe($presented);

        return response()->json(['status' => 'success', 'data' => $presented], 201);
    }

    public function driverMarkRead(Request $request)
    {
        $driver = $request->user()->driver;
        $conversation = ChatConversation::query()->where('driver_id', $driver->id)->first();
        if ($conversation) {
            $conversation->messages()
                ->where('sender_role', '!=', 'driver')
                ->whereNull('read_at')
                ->update(['read_at' => now()]);
        }
        return response()->json(['status' => 'success', 'message' => 'Pesan ditandai dibaca.']);
    }

    // --- ADMIN / SUPER ADMIN ENDPOINTS ---

    public function adminConversations(Request $request)
    {
        abort_unless(in_array($request->user()->role, ['super_admin', 'admin'], true), 403);

        $conversations = ChatConversation::query()
            ->with(['driver.user', 'deliveryOrder.unit'])
            ->orderByDesc('last_message_at')
            ->orderByDesc('id')
            ->get();

        return response()->json([
            'data' => $conversations->map(function (ChatConversation $conv) {
                $last = $conv->messages()->latest('id')->first();
                $unread = $conv->messages()->where('sender_role', 'driver')->whereNull('read_at')->count();
                return [
                    'id' => $conv->id,
                    'driver_id' => $conv->driver_id,
                    'driver_name' => $conv->driver?->user?->name ?: 'Supir PJL',
                    'driver_phone' => $conv->driver?->phone ?: $conv->driver?->user?->no_hp,
                    'driver_status' => $conv->driver?->status_tugas ?: 'standby',
                    'delivery_order_number' => $conv->deliveryOrder?->nomor_do ?: $conv->deliveryOrder?->number,
                    'plate_number' => $conv->deliveryOrder?->unit?->nomor_polisi ?: $conv->deliveryOrder?->unit?->license_plate,
                    'last_message' => $last?->body ?: ($last?->message_type === 'image' ? 'Mengirim foto bukti' : ($last?->message_type === 'location' ? 'Berbagi lokasi GPS' : '')),
                    'last_message_at' => ($conv->last_message_at ?: $last?->created_at)?->toISOString(),
                    'unread_count' => $unread,
                ];
            })->values(),
        ]);
    }

    public function adminMessages(Request $request, ChatConversation $conversation)
    {
        abort_unless(in_array($request->user()->role, ['super_admin', 'admin'], true), 403);
        $conversation->load(['driver.user', 'deliveryOrder.unit']);
        $messages = $conversation->messages()->with('sender')->orderBy('id')->limit(150)->get();

        return response()->json([
            'data' => [
                'conversation' => [
                    'id' => $conversation->id,
                    'driver_id' => $conversation->driver_id,
                    'driver_name' => $conversation->driver?->user?->name ?: 'Supir PJL',
                    'driver_phone' => $conversation->driver?->phone ?: $conversation->driver?->user?->no_hp,
                    'delivery_order_number' => $conversation->deliveryOrder?->nomor_do ?: $conversation->deliveryOrder?->number,
                    'plate_number' => $conversation->deliveryOrder?->unit?->nomor_polisi ?: $conversation->deliveryOrder?->unit?->license_plate,
                ],
                'messages' => $messages->map(fn (ChatMessage $m) => $this->presentMessage($m, $conversation->driver_id))->values(),
            ],
        ]);
    }

    public function adminSendMessage(Request $request, ChatConversation $conversation)
    {
        abort_unless(in_array($request->user()->role, ['super_admin', 'admin'], true), 403);
        $input = $request->validate([
            'body' => ['required_without:attachment', 'nullable', 'string', 'max:2000'],
            'attachment' => ['nullable', 'image', 'mimes:jpg,jpeg,png', 'max:5120'],
        ]);

        $file = $request->file('attachment');
        $attachmentPath = $file ? $file->store('chat-attachments/'.$conversation->id, 'public') : null;

        $message = ChatMessage::create([
            'conversation_id' => $conversation->id,
            'sender_user_id' => $request->user()->id,
            'sender_role' => 'admin',
            'message_type' => $attachmentPath ? 'image' : 'text',
            'body' => trim((string) ($input['body'] ?? '')),
            'attachment_path' => $attachmentPath,
        ]);

        $conversation->update(['last_message_at' => $message->created_at]);

        $presented = $this->presentMessage($message->load('sender'), $conversation->driver_id);
        $this->broadcastSafe($presented);

        return response()->json(['data' => $presented], 201);
    }

    public function adminMarkRead(Request $request, ChatConversation $conversation)
    {
        abort_unless(in_array($request->user()->role, ['super_admin', 'admin'], true), 403);
        $conversation->messages()
            ->where('sender_role', 'driver')
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        return response()->json(['status' => 'success']);
    }

    public static function recordCheckpointCard(int $driverId, int $deliveryOrderId, int $senderUserId, string $body, ?string $photoPath, array $metadata): void
    {
        $conversation = ChatConversation::query()->firstOrCreate(
            ['driver_id' => $driverId],
            ['delivery_order_id' => $deliveryOrderId, 'last_message_at' => now()],
        );

        $message = ChatMessage::create([
            'conversation_id' => $conversation->id,
            'sender_user_id' => $senderUserId,
            'sender_role' => 'driver',
            'message_type' => 'checkpoint_card',
            'body' => $body,
            'attachment_path' => $photoPath,
            'metadata_json' => $metadata,
        ]);

        $conversation->update([
            'delivery_order_id' => $deliveryOrderId,
            'last_message_at' => $message->created_at,
        ]);

        $presented = [
            'id' => $message->id,
            'conversation_id' => $conversation->id,
            'driver_id' => $driverId,
            'sender_role' => $message->sender_role,
            'sender_name' => $message->sender?->name ?: 'Supir',
            'message_type' => $message->message_type,
            'body' => $message->body,
            'attachment_url' => $photoPath ? asset('storage/'.ltrim($photoPath, '/')) : null,
            'metadata' => $metadata,
            'read_at' => null,
            'created_at' => $message->created_at?->toISOString(),
        ];

        try {
            event(new ChatMessageSent($presented));
        } catch (Throwable $error) {
            Log::warning('Reverb chat checkpoint card broadcast failed.', ['exception' => $error::class]);
        }
    }

    private function presentMessage(ChatMessage $message, int $driverId): array
    {
        return [
            'id' => $message->id,
            'conversation_id' => $message->conversation_id,
            'driver_id' => $driverId,
            'sender_role' => $message->sender_role,
            'sender_name' => $message->sender?->name ?: ($message->sender_role === 'admin' ? 'Admin Operasional' : 'Supir'),
            'message_type' => $message->message_type,
            'body' => $message->body ?: '',
            'attachment_url' => $message->attachment_path ? asset('storage/'.ltrim($message->attachment_path, '/')) : null,
            'metadata' => $message->metadata_json,
            'read_at' => $message->read_at?->toISOString(),
            'created_at' => $message->created_at?->toISOString(),
        ];
    }

    private function broadcastSafe(array $payload): void
    {
        try {
            event(new ChatMessageSent($payload));
        } catch (Throwable $error) {
            Log::warning('Reverb chat broadcast failed.', ['exception' => $error::class]);
        }
    }
}
