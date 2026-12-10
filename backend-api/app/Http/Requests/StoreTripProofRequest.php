<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreTripProofRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'kind' => ['required', 'in:initial_photo,pod,final_photo'],
            'file' => ['required', 'file', 'mimetypes:image/jpeg,image/png,image/webp,application/pdf', 'max:10240'],
            'recipient_name' => ['required_if:kind,pod', 'nullable', 'string', 'min:2', 'max:100'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'client_event_id' => ['required', 'uuid'],
        ];
    }
}
