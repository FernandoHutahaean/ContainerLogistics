<?php

namespace App\Enums;

enum DeliveryCheckpoint: string
{
    case DepartedPool = 'CP1_BERANGKAT';
    case ArrivedPickupDepot = 'CP2_TIBA_DEPO';
    case LeftPickupDepot = 'CP3_KELUAR_DEPO';
    case ArrivedCustomer = 'CP4_TIBA_TUJUAN';
    case ReturnedDepot = 'CP5_KEMBALI_DEPO';
    case EmptyContainerDropped = 'CP6_SELESAI';

    public function label(): string
    {
        return match ($this) {
            self::DepartedPool => 'Berangkat dari Pool',
            self::ArrivedPickupDepot => 'Tiba di Depo Pengambilan',
            self::LeftPickupDepot => 'Keluar Depo menuju Gudang Customer',
            self::ArrivedCustomer => 'Tiba dan bongkar di Gudang Customer',
            self::ReturnedDepot => 'Kembali ke Depo Pengembalian',
            self::EmptyContainerDropped => 'Selesai drop kontainer di Depo',
        };
    }

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
