<?php

namespace App\Enums;

enum DoStatus: string
{
    case Ready = 'siap_berangkat';
    case InTransit = 'dalam_perjalanan';
    case Completed = 'selesai';
    case Cancelled = 'dibatalkan';
}
