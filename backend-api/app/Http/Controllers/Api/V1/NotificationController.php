<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;

class NotificationController extends Controller
{
    public function index(Request $request)
    {
        $rows = $request->user()->notifications()->latest()->paginate(25);
        return response()->json(['data' => $rows->getCollection()->map(fn ($item) => [
            'id' => $item->id, 'type' => $item->type, 'data' => $item->data,
            'read_at' => $item->read_at?->toISOString(), 'created_at' => $item->created_at->toISOString(),
        ]), 'meta' => ['current_page' => $rows->currentPage(), 'last_page' => $rows->lastPage(), 'total' => $rows->total()]]);
    }

    public function read(Request $request, string $notification)
    {
        $record = $request->user()->notifications()->whereKey($notification)->firstOrFail();
        $record->markAsRead();
        return response()->noContent();
    }
}
