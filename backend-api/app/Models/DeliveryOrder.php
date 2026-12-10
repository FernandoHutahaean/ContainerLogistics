<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

class DeliveryOrder extends Model
{
    protected $fillable = [
        'customer_id', 'number', 'order_date', 'origin_name', 'origin_address', 'destination_name',
        'destination_address', 'planned_start_at', 'planned_end_at', 'status', 'notes', 'version', 'created_by',
        'nomor_do', 'driver_id', 'unit_id', 'nomor_kontainer', 'ukuran_kontainer', 'nomor_segel', 'nomor_npe',
        'catatan_muatan', 'lokasi_depo_asal', 'lokasi_tujuan', 'tanggal_muat', 'tarif_pengiriman',
        'waktu_mulai_gps', 'waktu_selesai', 'status_mobile',
        'sumber_do', 'lokasi_pickup_depo', 'kota_tujuan', 'no_do_perusahaan', 'file_do_perusahaan', 'nama_kapal', 'tgl_tiba', 'no_bl', 'no_aju',
        'party_kontainer', 'qty_packages', 'qty_metric_ton', 'depo_kembali',
    ];

    protected function casts(): array
    {
        return [
            'order_date' => 'date', 'planned_start_at' => 'immutable_datetime', 'planned_end_at' => 'immutable_datetime',
            'tanggal_muat' => 'date', 'tarif_pengiriman' => 'decimal:2', 'waktu_mulai_gps' => 'immutable_datetime',
            'waktu_selesai' => 'immutable_datetime',
            'tgl_tiba' => 'date', 'qty_packages' => 'integer', 'qty_metric_ton' => 'decimal:2',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(DeliveryOrderItem::class);
    }

    public function trips(): HasManyThrough
    {
        return $this->hasManyThrough(Trip::class, DeliveryOrderItem::class, 'delivery_order_id', 'delivery_order_item_id');
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function assignedDriver(): BelongsTo
    {
        return $this->belongsTo(Driver::class, 'driver_id');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function photos(): HasMany
    {
        return $this->hasMany(DoPhoto::class);
    }

    public function gpsLogs(): HasMany
    {
        return $this->hasMany(GpsLog::class);
    }

    public function checkpoints(): HasMany
    {
        return $this->hasMany(DoCheckpoint::class)->orderBy('checked_in_at')->orderBy('id');
    }

    public function getDepoKembaliAttribute($value): ?string
    {
        return $value
            ?: ($this->attributes['lokasi_pickup_depo'] ?? null)
            ?: ($this->attributes['lokasi_depo_asal'] ?? null)
            ?: ($this->attributes['origin_name'] ?? null);
    }
}
