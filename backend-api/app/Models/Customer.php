<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Customer extends Model
{
    protected $fillable = [
        'code', 'name', 'billing_address', 'phone', 'email', 'tax_number', 'is_active',
        'nama_perusahaan', 'pic_name', 'no_telp', 'alamat_penagihan', 'npwp',
    ];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function deliveryOrders(): HasMany
    {
        return $this->hasMany(DeliveryOrder::class);
    }
}
