<?php

namespace App\Services;

use App\Enums\PhotoVerificationStatus;
use App\Models\DoPhoto;
use App\Models\User;
use App\Support\ApiException;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PhotoVerificationService
{
    public function __construct(private readonly Audit $audit)
    {
    }

    public function verify(User $reviewer, DoPhoto $photo): DoPhoto
    {
        return $this->review($reviewer, $photo, PhotoVerificationStatus::Verified, null);
    }

    public function reject(User $reviewer, DoPhoto $photo, string $reason): DoPhoto
    {
        return $this->review($reviewer, $photo, PhotoVerificationStatus::Rejected, $reason);
    }

    private function review(User $reviewer, DoPhoto $photo, PhotoVerificationStatus $status, ?string $reason): DoPhoto
    {
        return DB::transaction(function () use ($reviewer, $photo, $status, $reason): DoPhoto {
            $record = DoPhoto::query()->whereKey($photo->id)->lockForUpdate()->firstOrFail();
            if ($record->status_verifikasi !== PhotoVerificationStatus::Pending->value) {
                throw new ApiException('Foto sudah diproses. Unggah ulang foto yang ditolak sebelum meninjau kembali.', 'PHOTO_ALREADY_REVIEWED', 409);
            }

            $before = ['status_verifikasi' => $record->status_verifikasi];
            $record->update([
                'status_verifikasi' => $status->value,
                'catatan_penolakan' => $reason,
                'verified_by' => $status === PhotoVerificationStatus::Verified ? $reviewer->id : null,
                'verified_at' => $status === PhotoVerificationStatus::Verified ? now() : null,
            ]);

            $order = $record->deliveryOrder()->with('assignedDriver.user')->firstOrFail();
            $driverUser = $order->assignedDriver?->user;
            $type = $status === PhotoVerificationStatus::Verified ? 'photo_verified' : 'photo_rejected';
            if ($driverUser) {
                $driverUser->notifications()->create([
                    'id' => (string) Str::uuid(),
                    'type' => $type,
                    'data' => [
                        'title' => $status === PhotoVerificationStatus::Verified ? 'Foto bukti diverifikasi' : 'Foto bukti ditolak',
                        'message' => $status === PhotoVerificationStatus::Verified
                            ? 'Foto tahap '.$record->tahap_foto.' untuk '.$order->number.' telah diverifikasi.'
                            : 'Foto tahap '.$record->tahap_foto.' untuk '.$order->number.' ditolak. Unggah ulang foto.',
                        'delivery_order_id' => $order->id,
                        'nomor_do' => $order->number,
                        'tahap_foto' => $record->tahap_foto,
                        'alasan' => $reason,
                    ],
                ]);
            }

            $this->audit->record(
                $reviewer,
                $type,
                'do_photo',
                $record->id,
                ['status_verifikasi' => $status->value],
                $before,
                $reason,
            );

            return $record->fresh('verifiedBy');
        }, 3);
    }
}
