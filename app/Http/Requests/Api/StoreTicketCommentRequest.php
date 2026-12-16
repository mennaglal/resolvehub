<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

class StoreTicketCommentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Ticket-level authorization is enforced by TicketPolicy in the controller.
    }

    public function rules(): array
    {
        return [
            'body' => ['required', 'string', 'max:10000'],
            'internal_is' => ['sometimes', 'boolean'],
            'attachments' => ['sometimes', 'array', 'max:5'],
            'attachments.*' => ['file', 'max:'.config('filesystems.ticket_attachment_max_kb', 10240), 'mimes:jpg,jpeg,png,webp,pdf,txt,csv,doc,docx,xls,xlsx'],
        ];
    }
}
