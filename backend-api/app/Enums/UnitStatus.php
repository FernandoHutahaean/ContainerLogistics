<?php

namespace App\Enums;

enum UnitStatus: string
{
    case Available = 'tersedia';
    case InTransit = 'dalam_perjalanan';
    case ServiceLocked = 'terkunci_servis';
}
