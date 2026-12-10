<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Model;

class Unit extends Model
{
    protected $fillable = [
        'code', 'license_plate', 'supported_container_size', 'administrative_status',
        'odometer_km', 'oli_pct', 'ban_pct', 'rem_pct', 'inspection_valid_until', 'registration_valid_until', 'kode_unit', 'nomor_polisi',
        'merk', 'jenis_kendaraan', 'tahun', 'status',
    ];

    protected function casts(): array
    {
        return ['inspection_valid_until' => 'date', 'registration_valid_until' => 'date'];
    }

    public function trips(): HasMany
    {
        return $this->hasMany(Trip::class);
    }

    public function maintenances(): HasMany
    {
        return $this->hasMany(Maintenance::class);
    }

    public function deliveryOrders(): HasMany
    {
        return $this->hasMany(DeliveryOrder::class);
    }
}
