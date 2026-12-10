<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

final class CloseTicketSimpleRequest extends FormRequest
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
            'minutes_spent' => ['nullable', 'integer', 'min:0'],
            'cost' => ['nullable', 'numeric', 'min:0'],
            'technical_report' => ['nullable', 'string', 'max:5000'],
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
            'minutes_spent' => __('common.minutes_spent'),
            'cost' => __('common.cost_2'),
            'technical_report' => __('common.technical_report_2'),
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
            'minutes_spent.integer' => __('validation.the_time_spent_must_be_a_whole_number_of_minutes'),
            'minutes_spent.min' => __('equipment.the_time_spent_cannot_be_a_negative_value'),
            'cost.numeric' => __('validation.the_cost_must_be_a_numerical_value'),
            'cost.min' => __('equipment.the_cost_cannot_be_a_negative_value'),
            'technical_report.max' => __('common.the_technical_report_cannot_exceed_5000_characters'),
        ];
    }
}
