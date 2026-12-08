<?php

namespace App\Http\Requests\Web;

use App\Services\StudentImportService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Throwable;

class UpdateStudentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() ?? false;
    }

    protected function prepareForValidation(): void
    {
        $rawBirthDate = $this->input('birth_date');
        $normalizedBirthDate = $rawBirthDate;

        if (is_scalar($rawBirthDate)) {
            $trimmedDate = trim((string) $rawBirthDate);
            if ($trimmedDate === '') {
                $normalizedBirthDate = null;
            } else {
                try {
                    $normalizedBirthDate = StudentImportService::normalizeBirthDate($trimmedDate);
                } catch (Throwable) {
                    $normalizedBirthDate = $trimmedDate;
                }
            }
        }

        $rawPin = $this->input('parent_pin');
        $normalizedPin = is_scalar($rawPin) && trim((string) $rawPin) !== ''
            ? trim((string) $rawPin)
            : null;

        $this->merge([
            'birth_date' => $normalizedBirthDate,
            'parent_pin' => $normalizedPin,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $studentId = $this->route('student')?->id;

        return [
            'class_id' => ['required', 'integer', 'exists:classes,id'],
            'nis' => ['required', 'string', 'max:30', Rule::unique('students', 'nis')->ignore($studentId)],
            'full_name' => ['required', 'string', 'max:150'],
            'birth_date' => ['nullable', 'date', 'before_or_equal:today'],
            'parent_pin' => ['nullable', 'string', 'digits:6'],
            'student_type' => ['required', 'in:reguler,pondok'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'birth_date.date' => 'Format tanggal lahir tidak valid.',
            'birth_date.before_or_equal' => 'Tanggal lahir tidak boleh melebihi tanggal hari ini.',
            'parent_pin.digits' => 'PIN override orang tua harus tepat 6 digit angka.',
        ];
    }
}
