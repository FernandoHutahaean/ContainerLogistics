<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateDeliveryOrderRequest extends FormRequest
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
            'expected_version' => ['required', 'integer', 'min:1'],
            'customer_id' => ['sometimes', 'required', 'integer', 'exists:customers,id'],
            'order_date' => ['sometimes', 'required', 'date_format:Y-m-d'],
            'origin_name' => ['sometimes', 'required', 'string', 'max:150'],
            'origin_address' => ['sometimes', 'required', 'string', 'max:5000'],
            'destination_name' => ['sometimes', 'required', 'string', 'max:150'],
            'destination_address' => ['sometimes', 'required', 'string', 'max:5000'],
            'planned_start_at' => ['sometimes', 'required', 'date'],
            'planned_end_at' => ['sometimes', 'required', 'date', 'after:planned_start_at'],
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
            'items' => ['sometimes', 'required', 'array', 'min:1', 'max:50'],
            'items.*.cargo_type' => ['required_with:items', 'string', 'max:120'],
            'items.*.container_size' => ['required_with:items', 'in:20ft,40ft'],
            'items.*.quantity' => ['required_with:items', 'integer', 'min:1', 'max:1000'],
            'items.*.unit_price' => ['required_with:items', 'numeric', 'min:0', 'max:9999999999999999.99'],
        ];
    }
}
