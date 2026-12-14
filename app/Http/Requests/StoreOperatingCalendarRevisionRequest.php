<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

final class StoreOperatingCalendarRevisionRequest extends FormRequest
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
        return [
            'timezone' => ['required', 'string', 'max:64', 'timezone'],
            'effective_from' => ['required', 'date'],
            'shifts' => ['required', 'array', 'min:1', 'max:100'],
            'shifts.*.weekday' => ['required', 'integer', 'between:1,7'],
            'shifts.*.start_time' => ['required', 'date_format:H:i'],
            'shifts.*.end_time' => ['required', 'date_format:H:i'],
            'exceptions' => ['nullable', 'array', 'max:100'],
            'exceptions.*.date' => ['required', 'date'],
            'exceptions.*.is_closed' => ['sometimes', 'boolean'],
            'exceptions.*.notes' => ['nullable', 'string', 'max:500'],
            'exceptions.*.intervals' => ['nullable', 'array', 'max:20'],
            'exceptions.*.intervals.*.start_time' => ['required_with:exceptions.*.intervals', 'date_format:H:i'],
            'exceptions.*.intervals.*.end_time' => ['required_with:exceptions.*.intervals', 'date_format:H:i'],
        ];
    }
}
