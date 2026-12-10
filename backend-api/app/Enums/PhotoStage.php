<?php

namespace App\Enums;

enum PhotoStage: string
{
    case DepotPickup = 'ambil_depo';
    case DestinationArrival = 'tiba_tujuan';
    case DepotReturn = 'kembali_depo';

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
