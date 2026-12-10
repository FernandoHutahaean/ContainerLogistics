<?php

namespace App\Enums;

enum DeliveryProofKind: string
{
    case Container = 'foto_kontainer';
    case Seal = 'foto_segel';
    case SignedWaybill = 'surat_jalan_ttd';

    public function label(): string
    {
        return match ($this) {
            self::Container => 'Foto kontainer',
            self::Seal => 'Foto segel',
            self::SignedWaybill => 'Surat Jalan bertanda tangan penerima',
        };
    }

    public function photoStage(): PhotoStage
    {
        return match ($this) {
            self::Container => PhotoStage::DepotPickup,
            self::Seal => PhotoStage::DestinationArrival,
            self::SignedWaybill => PhotoStage::DepotReturn,
        };
    }

    public static function fromPhotoStage(string $stage): self
    {
        return match (PhotoStage::from($stage)) {
            PhotoStage::DepotPickup => self::Container,
            PhotoStage::DestinationArrival => self::Seal,
            PhotoStage::DepotReturn => self::SignedWaybill,
        };
    }

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
