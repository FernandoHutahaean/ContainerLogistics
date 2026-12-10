<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreTripLocationsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'locations' => ['required', 'array', 'min:1', 'max:50'],
            'locations.*.latitude' => ['required', 'numeric', 'between:-90,90'],
            'locations.*.longitude' => ['required', 'numeric', 'between:-180,180'],
            'locations.*.accuracy_m' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'locations.*.speed_kph' => ['nullable', 'numeric', 'min:0', 'max:300'],
            'locations.*.recorded_at' => ['required', 'date', 'before_or_equal:'.now()->addMinutes(5)->toISOString()],
            'locations.*.client_event_id' => ['required', 'uuid', 'distinct'],
        ];
    }
}
