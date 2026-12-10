<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Support\Str;

class AssignTripRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->filled('container_number')) {
            $this->merge(['container_number' => Str::upper(trim((string) $this->input('container_number')))]);
        }
    }

    public function rules(): array
    {
        return [
            'unit_id' => ['required', 'integer', Rule::exists('units', 'id')->where(fn ($query) => $query->where('status', 'tersedia'))],
            'driver_id' => ['required', 'integer', 'exists:drivers,id'],
            'container_id' => ['nullable', 'required_without:container_number', 'integer', 'exists:containers,id'],
            'container_number' => ['nullable', 'required_without:container_id', 'string', 'max:30', 'exists:containers,number'],
            'planned_start_at' => ['required', 'date'],
            'planned_end_at' => ['required', 'date', 'after:planned_start_at'],
            'expected_do_version' => ['required', 'integer', 'min:1'],
        ];
    }
}
