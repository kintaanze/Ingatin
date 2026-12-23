<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ReportPlaybackRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'status' => ['required', Rule::in(['played', 'failed'])],
            'error_code' => ['required_if:status,failed', 'nullable', 'string', 'max:64'],
            'message' => ['required_if:status,failed', 'nullable', 'string', 'max:1000'],
        ];
    }
}
