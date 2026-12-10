<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class AssignTechnicianToTicketRequest extends FormRequest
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
            'technician_id' => [
                'nullable',
                'integer',
                Rule::exists(User::class, 'id'),
            ],
        ];
    }

    public function attributes(): array
    {
        return [
            'technician_id' => __('common.technical_3'),
        ];
    }

    public function messages(): array
    {
        return [
            'technician_id.required' => __('validation.the_technical_field_is_mandatory'),
            'technician_id.integer' => __('validation.the_technician_identifier_must_be_an_integer'),
            'technician_id.exists' => __('validation.the_selected_technician_is_invalid'),
        ];
    }
}
