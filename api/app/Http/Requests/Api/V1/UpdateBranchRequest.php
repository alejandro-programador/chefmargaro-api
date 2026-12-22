<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class UpdateBranchRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'string', 'max:100'],
            'address' => ['nullable', 'string', 'max:200'],
            'phone' => ['nullable', 'string', 'max:20'],
            'opens_at' => ['nullable', 'date_format:H:i'],
            'closes_at' => ['nullable', 'date_format:H:i'],
            'warning_minutes' => ['sometimes', 'integer', 'min:0', 'max:480'],
            'orders_paused' => ['sometimes', 'boolean'],
            'msg_closing_soon' => ['nullable', 'string', 'max:500'],
            'msg_closed_checkout' => ['nullable', 'string', 'max:500'],
            'msg_resting' => ['nullable', 'string', 'max:500'],
        ];
    }
}
