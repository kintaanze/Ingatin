<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateReminderSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'enabled' => ['required', 'boolean'],
            'first_reminder_minutes' => ['nullable', 'integer', 'between:1,20160'],
            'follow_up_minutes' => ['nullable', 'integer', 'between:1,20160'],
            'quiet_hours_start' => ['nullable', 'date_format:H:i'],
            'quiet_hours_end' => ['nullable', 'date_format:H:i'],
            'weekdays_only' => ['required', 'boolean'],
            'app_channel_enabled' => ['required', 'boolean'],
            'device_channel_enabled' => ['required', 'boolean'],
            'timezone' => ['required', 'timezone'],
        ];
    }

    /**
     * @return array<int, \Closure(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->hasAny(['quiet_hours_start', 'quiet_hours_end'])) {
                    return;
                }

                $start = $this->input('quiet_hours_start');
                $end = $this->input('quiet_hours_end');

                if (($start === null) !== ($end === null)) {
                    $validator->errors()->add('quiet_hours_end', 'Isi kedua batas waktu tenang atau kosongkan keduanya.');

                    return;
                }

                if ($start !== null && $start === $end) {
                    $validator->errors()->add('quiet_hours_end', 'Waktu mulai dan selesai tidak boleh sama.');
                }
            },
        ];
    }
}
