<?php

namespace App\Http\Requests\Settings;

use App\Concerns\PasswordValidationRules;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class ProfileDeleteRequest extends FormRequest
{
    use PasswordValidationRules;

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        // Typing DELETE confirms, as the apps' "confirm" does: an account made
        // with a phone OTP has no password to type (QA 17 Dec 2026).
        if ($this->filled('confirm')) {
            return [
                'confirm' => ['required', 'string', 'in:DELETE,delete'],
            ];
        }

        return [
            'password' => $this->currentPasswordRules(),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['confirm.in' => __('Type DELETE to confirm.')];
    }
}
