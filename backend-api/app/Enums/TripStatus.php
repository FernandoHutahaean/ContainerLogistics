<?php

namespace App\Enums;

enum TripStatus: string
{
    case Assigned = 'assigned';
    case Accepted = 'accepted';
    case InTransit = 'in_transit';
    case Arrived = 'arrived';
    case Completed = 'completed';
    case Cancelled = 'cancelled';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Assigned => 'Ditugaskan',
            self::Accepted => 'Diterima',
            self::InTransit => 'Dalam perjalanan',
            self::Arrived => 'Tiba di tujuan',
            self::Completed => 'Selesai',
            self::Cancelled => 'Dibatalkan',
            self::Failed => 'Gagal diselesaikan',
        };
    }

    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Assigned => [self::Accepted->value],
            self::Accepted => [self::InTransit->value],
            self::InTransit => [self::Arrived->value],
            self::Arrived => [self::Completed->value],
            default => [],
        };
    }
}
