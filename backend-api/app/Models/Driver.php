<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Driver extends Model
{
    protected $fillable = [
        'user_id', 'employee_code', 'phone', 'license_number', 'license_type', 'license_expires_at',
        'profile_photo_path', 'is_active', 'nomor_sim', 'masa_berlaku_sim', 'alamat', 'foto_profil', 'status_tugas',
    ];
    protected $hidden = ['license_number'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'license_expires_at' => 'date', 'masa_berlaku_sim' => 'date'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function trips(): HasMany
    {
        return $this->hasMany(Trip::class);
    }

    public function deliveryOrders(): HasMany
    {
        return $this->hasMany(DeliveryOrder::class);
    }
}
