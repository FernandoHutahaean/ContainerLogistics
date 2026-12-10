<?php

namespace App\Enums;

enum PhotoVerificationStatus: string
{
    case Pending = 'menunggu';
    case Verified = 'terverifikasi';
    case Rejected = 'ditolak';
}