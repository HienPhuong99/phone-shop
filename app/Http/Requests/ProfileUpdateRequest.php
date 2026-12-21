<?php

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProfileUpdateRequest extends FormRequest
{
    /**
     * An address typed or autofilled with capitals is the same address.
     */
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => mb_strtolower($this->input('email'))]);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            // A number saved before the format check existed must not block
            // saving a new name or email; it is checked once it is edited.
            'phone' => $this->input('phone') === $this->user()->phone ? ['nullable', 'string', 'max:20'] : User::PHONE_RULE,
            'email' => [
                'required',
                'string',
                'lowercase',
                'email',
                'max:255',
                Rule::unique(User::class)->ignore($this->user()->id),
            ],
            // Moving the sign-in email is how a stolen session becomes a stolen
            // account (new email -> forgot password), so it needs the password.
            'current_password' => [
                'bail',
                Rule::requiredIf(fn () => ! is_string($this->input('email')) || mb_strtolower($this->input('email')) !== mb_strtolower($this->user()->email)),
                'nullable',
                'string',
                'current_password',
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'current_password.required' => 'Nhập mật khẩu hiện tại để đổi email.',
            'current_password.current_password' => 'Mật khẩu hiện tại không đúng.',
        ];
    }
}
