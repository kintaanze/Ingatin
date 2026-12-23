<?php

namespace App\Http\Requests;

use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateReminderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'task_id' => [
                'required',
                'integer',
                Rule::exists('tasks', 'id')->where(
                    fn (Builder $query) => $query
                        ->where('user_id', $this->user()->id)
                        ->where('status', 'pending'),
                ),
            ],
            'scheduled_at' => ['required', 'date'],
            'channel' => ['required', Rule::in(['app', 'device'])],
        ];
    }
}
