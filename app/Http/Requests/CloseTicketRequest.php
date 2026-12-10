<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

final class CloseTicketRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'actual_cost' => ['required', 'numeric', 'min:0'],
            'minutes_spent' => ['nullable', 'integer', 'min:0'],
            'report' => ['nullable', 'string', 'max:5000'],
            'force' => ['nullable', 'boolean'],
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
            'actual_cost' => __('common.real_cost'),
            'report' => __('common.technical_report_2'),
            'force' => __('common.force_quit'),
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
            'actual_cost.required' => __('validation.actual_cost_is_required'),
            'actual_cost.numeric' => __('validation.the_actual_cost_must_be_a_numerical_value'),
            'actual_cost.min' => __('equipment.the_actual_cost_cannot_be_a_negative_value'),
            'report.max' => __('common.the_technical_report_cannot_exceed_5000_characters'),
            'force.boolean' => __('validation.the_force_quit_field_must_be_true_or_false'),
        ];
    }
}
