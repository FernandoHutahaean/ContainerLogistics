<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreDeliveryOrderRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        foreach (['nomor_kontainer', 'nomor_segel', 'nomor_npe'] as $field) {
            if ($this->filled($field)) {
                $this->merge([$field => mb_strtoupper(trim((string) $this->input($field)))]);
            }
        }
    }

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'customer_id' => ['required', 'integer', 'exists:customers,id'],
            'order_date' => ['required', 'date_format:Y-m-d'],
            'origin_name' => ['required', 'string', 'max:150'],
            'origin_address' => ['required', 'string', 'max:5000'],
            'destination_name' => ['required', 'string', 'max:150'],
            'destination_address' => ['required', 'string', 'max:5000'],
            'planned_start_at' => ['required', 'date'],
            'planned_end_at' => ['required', 'date', 'after:planned_start_at'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'sumber_do' => ['sometimes', 'in:perusahaan_pengirim,internal_pjl'],
            'lokasi_pickup_depo' => ['nullable', 'string', 'max:200'],
            'depo_kembali' => ['nullable', 'string', 'max:150'],
            'kota_tujuan' => ['nullable', 'string', 'max:150'],
            'no_do_perusahaan' => ['nullable', 'string', 'max:100'],
            'file_do_perusahaan' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
            'nama_kapal' => ['nullable', 'string', 'max:120'],
            'tgl_tiba' => ['nullable', 'date_format:Y-m-d'],
            'no_bl' => ['nullable', 'string', 'max:100'],
            'no_aju' => ['nullable', 'string', 'max:100'],
            'party_kontainer' => ['nullable', 'string', 'max:50'],
            'qty_packages' => ['nullable', 'integer', 'min:0', 'max:4294967295'],
            'qty_metric_ton' => ['nullable', 'numeric', 'min:0', 'max:99999999.99'],
            'nomor_kontainer' => ['nullable', 'string', 'regex:/^[A-Z]{4}\d{6,7}$/', 'max:11'],
            'nomor_segel' => ['nullable', 'string', 'max:80'],
            'nomor_npe' => ['nullable', 'string', 'max:80'],
            'items' => ['required', 'array', 'min:1', 'max:50'],
            'items.*.cargo_type' => ['required', 'string', 'max:120'],
            'items.*.container_size' => ['required', 'in:20ft,40ft'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:1000'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0', 'max:9999999999999999.99'],
            'assignment' => ['sometimes', 'array'],
            'assignment.unit_id' => ['required_with:assignment', 'integer', Rule::exists('units', 'id')->where(fn ($query) => $query->where('status', 'tersedia'))],
            'assignment.driver_id' => ['required_with:assignment', 'integer', 'exists:drivers,id'],
            'assignment.container_id' => [
                'nullable', Rule::requiredIf($this->has('assignment') && ! $this->filled('assignment.container_number')),
                'integer', 'exists:containers,id',
            ],
            'assignment.container_number' => [
                'nullable', Rule::requiredIf($this->has('assignment') && ! $this->filled('assignment.container_id')),
                'string', 'max:30', 'exists:containers,number',
            ],
        ];
    }

    public function attributes(): array
    {
        return [
            'sumber_do' => 'sumber Delivery Order',
            'no_do_perusahaan' => 'nomor DO perusahaan',
            'file_do_perusahaan' => 'berkas DO perusahaan',
            'lokasi_pickup_depo' => 'gudang atau lap asal',
            'nama_kapal' => 'nama kapal',
            'tgl_tiba' => 'tanggal tiba',
            'no_bl' => 'nomor B/L',
            'no_aju' => 'nomor AJU',
            'kota_tujuan' => 'kota atau kawasan tujuan',
            'party_kontainer' => 'party kontainer',
            'qty_packages' => 'jumlah packages',
            'qty_metric_ton' => 'berat Metric Ton',
            'nomor_kontainer' => 'nomor kontainer',
            'nomor_segel' => 'nomor segel',
            'nomor_npe' => 'nomor NPE',
            'items.*.cargo_type' => 'jenis barang atau muatan',
            'items.*.container_size' => 'ukuran kontainer',
            'items.*.quantity' => 'jumlah kontainer',
            'items.*.unit_price' => 'tarif per kontainer',
        ];
    }

    public function messages(): array
    {
        return [
            'file_do_perusahaan.mimes' => 'Berkas DO perusahaan harus berupa PDF, JPG, JPEG, atau PNG.',
            'file_do_perusahaan.max' => 'Ukuran berkas DO perusahaan maksimal 10 MB.',
            'tgl_tiba.date_format' => 'Tanggal tiba harus menggunakan format tanggal yang valid.',
            'nomor_kontainer.regex' => 'Format nomor kontainer tidak valid. Contoh: CONT001234.',
            'items.required' => 'Tambahkan minimal satu rincian muatan.',
            'items.*.container_size.in' => 'Ukuran kontainer hanya boleh 20ft atau 40ft.',
        ];
    }
}
