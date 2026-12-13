<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\EquipmentMeterTypeEnum;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreEquipmentMeterReadingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $meterType = EquipmentMeterTypeEnum::normalize($this->input('meter_type'));

        $valueRules = $meterType === EquipmentMeterTypeEnum::Cycles
            ? ['required', 'string', 'regex:/^\d{1,12}$/']
            : ['required', 'string', 'regex:/^\d{1,12}(\.\d{1,2})?$/'];

        return [
            'meter_type' => ['required', Rule::enum(EquipmentMeterTypeEnum::class)],
            'value' => $valueRules,
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'value.regex' => __('validation.the_value_must_be_a_positive_number_with_the_correct_precision'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'meter_type' => __('equipment.meter_type'),
            'value' => __('equipment.reading'),
            'notes' => __('common.notes'),
        ];
    }
}
