<?php

namespace App\Enums;

enum Role: string
{
    case SuperAdmin = 'super_admin';
    case Admin = 'admin';
    case Mekanik = 'mekanik';
    case Supir = 'supir';

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
