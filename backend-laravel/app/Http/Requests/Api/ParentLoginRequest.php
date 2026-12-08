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
        $rawNis = $this->input('nis');
        $rawPin = $this->input('pin') ?? $this->input('parent_pin');

        $normalizedPin = null;
        if (is_scalar($rawPin)) {
            $normalizedPin = preg_replace('/\D+/', '', trim((string) $rawPin)) ?? '';
        } elseif ($rawPin !== null) {
            $normalizedPin = $rawPin;
        }

        $this->merge([
            'nis' => is_scalar($rawNis) ? trim((string) $rawNis) : $rawNis,
            'pin' => $normalizedPin,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'nis' => ['required', 'string', 'max:30'],
            'pin' => ['required', 'string', 'digits:6'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'nis.required' => 'Nomor Induk Siswa (NIS) wajib diisi.',
            'pin.required' => 'PIN tanggal lahir (6 digit DDMMYY) wajib diisi.',
            'pin.digits' => 'PIN akses harus berupa tepat 6 digit angka (DDMMYY).',
        ];
    }
}
