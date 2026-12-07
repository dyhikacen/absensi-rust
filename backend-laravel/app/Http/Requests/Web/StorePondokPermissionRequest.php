<?php

namespace App\Http\Requests\Web;

use Carbon\Carbon;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StorePondokPermissionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isPengurusPondok() ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'student_id' => [
                'required',
                'integer',
                Rule::exists('students', 'id')
                    ->where('student_type', 'pondok')
                    ->where('is_active', true),
            ],
            'type' => ['required', 'in:sakit,izin'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'reason' => ['required', 'string', 'max:1000'],
        ];
    }

    /**
     * Ensure permission date span does not exceed 31 days in a single submission.
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $start = Carbon::parse($this->input('start_date'));
            $end = Carbon::parse($this->input('end_date'));

            if ($start->diffInDays($end) > 30) {
                $validator->errors()->add('end_date', 'Rentang tanggal izin maksimal 31 hari dalam satu pengajuan.');
            }
        });
    }
}
