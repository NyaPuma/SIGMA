<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

final class BudgetDecisionRequest extends FormRequest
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
            'decision' => ['required', 'string', 'in:approve,reject'],
            'feedback' => ['nullable', 'string', 'max:5000', 'required_if:decision,reject'],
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
            'decision' => __('common.decision'),
            'feedback' => __('ui.feedback_justification'),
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
            'decision.required' => __('common.the_budget_decision_is_mandatory'),
            'decision.in' => __('validation.the_decision_must_be_approve_or_reject'),
            'feedback.required_if' => __('ui.it_is_mandatory_to_provide_feedback_justification_when_rejec'),
            'feedback.max' => __('ui.feedback_cannot_exceed_5000_characters'),
        ];
    }
}
