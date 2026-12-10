<?php

namespace App\Enums;

enum MaintenanceStatus: string
{
    case InService = 'sedang_servis';
    case Completed = 'selesai';
}
