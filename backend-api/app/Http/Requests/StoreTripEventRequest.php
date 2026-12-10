<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreTripEventRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'kind' => ['required', 'in:depot_arrival,loading,rest,breakdown,unloading,other'],
            'location_label' => ['nullable', 'string', 'max:180'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'started_at' => ['nullable', 'date', 'before_or_equal:'.now()->addMinutes(5)->toISOString()],
            'ended_at' => ['nullable', 'date', 'after_or_equal:started_at', 'before_or_equal:'.now()->addMinutes(5)->toISOString()],
            'notes' => ['nullable', 'string', 'max:2000'],
            'client_event_id' => ['required', 'uuid'],
        ];
    }
}
