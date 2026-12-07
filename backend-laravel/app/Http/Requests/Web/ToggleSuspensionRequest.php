<?php

namespace App\Http\Requests\Web;

use Illuminate\Foundation\Http\FormRequest;

class ToggleSuspensionRequest extends FormRequest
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
            'is_suspended' => ['required', 'boolean'],
            'suspension_reason' => ['required_if:is_suspended,1,true', 'nullable', 'string', 'max:255'],
        ];
    }
}
