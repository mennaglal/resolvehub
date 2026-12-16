<?php

namespace App\Http\Requests\Api;

use App\Http\Requests\Api\Concerns\ValidatesAttachments;
use Illuminate\Foundation\Http\FormRequest;

class StoreCommentRequest extends FormRequest
{
    use ValidatesAttachments;

    public function authorize(): bool
    {
        return $this->user()->can('comment', $this->route('ticket'));
    }

    public function rules(): array
    {
        return [
            'body' => ['required', 'string', 'max:10000'],

            // Staff may mark a comment internal. A customer may only send "no":
            // asking for an internal note is an error, not something to ignore silently.
            'is_internal' => $this->user()->isStaff()
                ? ['sometimes', 'boolean']
                : ['sometimes', 'declined'],

            ...$this->attachmentRules(required: false),
        ];
    }
}
