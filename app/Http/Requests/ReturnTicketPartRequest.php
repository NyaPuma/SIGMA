<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\Part;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ReturnTicketPartRequest extends FormRequest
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
            'part_id' => ['required', 'integer', Rule::exists(Part::class, 'id')],
            'quantity' => ['required', 'integer', 'min:1', 'max:100000'],
            'idempotency_key' => ['required', 'string', 'max:64'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'part_id' => __('common.part'),
            'quantity' => __('common.quantity'),
            'idempotency_key' => __('common.request_key'),
        ];
    }
}
