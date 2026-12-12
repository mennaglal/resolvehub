<?php

namespace App\Http\Requests\Api;

use App\Enums\TicketPriority;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateTicketRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('ticket'));
    }

    public function rules(): array
    {
        // `sometimes`: only the fields that are sent get validated and updated.
        // Status is intentionally absent: it changes only through /status.
        return [
            'category_id' => [
                'sometimes',
                'integer',
                Rule::exists('ticket_categories', 'id')->where('is_active', true),
            ],
            'subject' => ['sometimes', 'string', 'max:255'],
            'description' => ['sometimes', 'string'],
            'priority' => ['sometimes', Rule::enum(TicketPriority::class)],
        ];
    }
}
