<?php

namespace App\Enums;

enum PaymentStatus: string
{
    case Unpaid = 'belum_dibayar';
    case Paid = 'lunas';
}
