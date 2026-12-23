<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ReportDeviceErrorRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge([
            'idempotency_key' => $this->header('Idempotency-Key'),
        ]);
    }

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'idempotency_key' => ['required', 'uuid'],
            'error_code' => ['required', 'string', 'max:64'],
            'message' => ['required', 'string', 'max:1000'],
            'severity' => ['nullable', Rule::in(['info', 'warning', 'error', 'critical'])],
            'occurred_at' => ['nullable', 'date'],
        ];
    }
}
