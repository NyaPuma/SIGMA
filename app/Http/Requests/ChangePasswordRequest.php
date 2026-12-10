<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

final class ChangePasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $rule = Password::min(8)
            ->letters()
            ->mixedCase()
            ->numbers()
            ->symbols();

        if (! app()->environment('testing')) {
            $rule->uncompromised();
        }

        return [
            'current_password' => ['required', 'string'],
            'new_password' => ['required', 'string', 'different:current_password', $rule],
        ];
    }

    /**
     * Get custom attributes for validator errors.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'current_password' => __('auth.current_password_2'),
            'new_password' => __('auth.new_password_4'),
        ];
    }

    /**
     * Get the error messages for the defined validation rules.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'current_password.required' => __('auth.the_current_password_is_required'),
            'current_password.current_password' => __('auth.the_current_password_is_incorrect'),
            'new_password.required' => __('auth.the_new_password_is_mandatory'),
            'new_password.different' => __('auth.the_new_password_must_be_different_from_the_current_password'),
        ];
    }
}
