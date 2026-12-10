<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class TripStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'to_status' => ['required', 'in:accepted,in_transit,arrived,completed'],
            'version' => ['required', 'integer', 'min:1'],
            'client_event_id' => ['required', 'uuid'],
            'client_occurred_at' => ['nullable', 'date', 'before_or_equal:'.now()->addMinutes(5)->toISOString()],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
