<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SendNotificationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'channel' => 'required|string|in:sms,email',
            'message' => 'required|string|min:1|max:10000',
            'recipient_ids' => 'required|array|min:1|max:1000',
            'recipient_ids.*' => 'required|string|max:255',
            'priority' => 'sometimes|string|in:transactional,marketing',
            'idempotency_key' => 'sometimes|string|max:255',
        ];
    }

    public function messages(): array
    {
        return [
            'recipient_ids.required' => 'At least one recipient is required.',
            'recipient_ids.*.string' => 'Each recipient must be a valid identifier.',
        ];
    }
}
