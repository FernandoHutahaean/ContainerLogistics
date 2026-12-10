<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Location extends Model
{
    protected $fillable = [
        'code',
        'name',
        'island',
        'type',
        'province',
        'latitude',
        'longitude',
        'geofence_radius_m',
        'is_active',
    ];

    protected $casts = [
        'latitude' => 'float',
        'longitude' => 'float',
        'geofence_radius_m' => 'integer',
        'is_active' => 'boolean',
    ];
}
