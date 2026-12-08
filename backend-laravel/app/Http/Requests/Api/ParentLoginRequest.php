<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

class ParentLoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'nis' => is_scalar($this->input('nis')) ? trim((string) $this->input('nis')) : $this->input('nis'),
            'parent_pin' => is_scalar($this->input('parent_pin')) ? trim((string) $this->input('parent_pin')) : $this->input('parent_pin'),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'nis' => ['required', 'string', 'max:30'],
            'parent_pin' => ['required', 'string', 'digits:6'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'nis.required' => 'Nomor Induk Siswa (NIS) wajib diisi.',
            'parent_pin.required' => 'PIN Orang Tua wajib diisi.',
            'parent_pin.digits' => 'PIN Orang Tua harus berupa tepat 6 digit angka.',
        ];
    }
}
