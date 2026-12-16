<?php

namespace App\Http\Requests\Api;

use App\Http\Requests\Api\Concerns\ValidatesAttachments;
use Illuminate\Foundation\Http\FormRequest;

class StoreTicketAttachmentRequest extends FormRequest
{
    use ValidatesAttachments;

    public function authorize(): bool
    {
        return $this->user()->can('comment', $this->route('ticket'));
    }

    public function rules(): array
    {
        return $this->attachmentRules(required: true);
    }
}
