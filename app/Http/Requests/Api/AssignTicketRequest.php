<?php

namespace App\Http\Requests\Api;

use App\Enums\Role;
use App\Enums\TicketStatus;
use App\Models\Ticket;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class AssignTicketRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('assign', $this->route('ticket'));
    }

    public function rules(): array
    {
        return [
            // The target must be an existing support agent (not a customer or admin).
            'agent_id' => [
                'required',
                'integer',
                Rule::exists('users', 'id')->where('role', Role::SupportAgent->value),
            ],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                /** @var Ticket $ticket */
                $ticket = $this->route('ticket');

                if ($ticket->status === TicketStatus::Closed) {
                    $validator->errors()->add('ticket', 'A closed ticket cannot be assigned.');
                }
            },
        ];
    }
}
