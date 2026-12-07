<?php

namespace App\Http\Requests\Web;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateStudentRequest extends FormRequest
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
        $studentId = $this->route('student')?->id;

        return [
            'class_id' => ['required', 'integer', 'exists:classes,id'],
            'nis' => ['required', 'string', 'max:30', Rule::unique('students', 'nis')->ignore($studentId)],
            'full_name' => ['required', 'string', 'max:150'],
            'student_type' => ['required', 'in:reguler,pondok'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }
}
