<?php

namespace App\Http\Requests\Web;

use Illuminate\Foundation\Http\FormRequest;

class UpdateAttendanceSettingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'check_in_start' => ['required', 'date_format:H:i,H:i:s'],
            'late_threshold_time' => ['required', 'date_format:H:i,H:i:s'],
            'auto_alpa_time' => ['required', 'date_format:H:i,H:i:s'],
            'is_school_day' => ['nullable', 'boolean'],
        ];
    }
}
