<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BillingSourceClaim extends Model
{
    protected $fillable = ['source_type', 'source_id', 'invoice_id'];
}
