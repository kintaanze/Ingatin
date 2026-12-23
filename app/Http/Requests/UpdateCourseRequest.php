<?php

namespace App\Http\Requests;

use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCourseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'code' => [
                'nullable',
                'string',
                'max:255',
                Rule::unique('courses', 'code')->where(
                    fn (Builder $query) => $query->where('user_id', $this->user()->id),
                )->ignore($this->route('course')),
            ],
            'lecturer' => ['nullable', 'string', 'max:255'],
            'semester' => ['nullable', 'string', 'max:255'],
        ];
    }
}
