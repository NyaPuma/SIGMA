<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\Operating\OperatingCalendar;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class AssignOperatingCalendarRequest extends FormRequest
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
            'operating_calendar_id' => ['required', 'integer', Rule::exists(OperatingCalendar::class, 'id')],
            'effective_from' => ['required', 'date'],
        ];
    }
}
