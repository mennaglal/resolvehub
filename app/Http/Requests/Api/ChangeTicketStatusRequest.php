<?php

namespace App\Http\Requests\Api;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class ChangeTicketStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('changeStatus', $this->route('ticket'));
    }

    public function rules(): array
    {
        return [
            'status' => ['required', Rule::enum(TicketStatus::class)],
        ];
    }

    /**
     * Reject transitions the ticket's current status does not allow.
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->has('status')) {
                    return;
                }

                /** @var Ticket $ticket */
                $ticket = $this->route('ticket');
                $to = $this->enum('status', TicketStatus::class);

                if (! $ticket->status->canTransitionTo($to)) {
                    $validator->errors()->add(
                        'status',
                        "A ticket cannot move from [{$ticket->status->value}] to [{$to->value}]."
                    );
                }
            },
        ];
    }
}
