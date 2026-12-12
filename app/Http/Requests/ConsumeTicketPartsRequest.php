<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\Part;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ConsumeTicketPartsRequest extends FormRequest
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
            'items' => ['required', 'array', 'min:1', 'max:20'],
            // `distinct` rejects the same part twice; the service also merges duplicates.
            'items.*.part_id' => ['required', 'integer', 'distinct', Rule::exists(Part::class, 'id')],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:100000'],
            'idempotency_key' => ['required', 'string', 'max:64'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'items' => __('common.parts'),
            'items.*.part_id' => __('common.part'),
            'items.*.quantity' => __('common.quantity'),
            'idempotency_key' => __('common.request_key'),
        ];
    }
}
