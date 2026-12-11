<?php

namespace App\Models;

use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Exceptions\InvalidTicketTransition;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Ticket extends Model
{
    use HasFactory;

    protected $fillable = [
        'customer_id',
        'assigned_to',
        'category_id',
        'subject',
        'description',
        'status',
        'priority',
    ];

    protected function casts(): array
    {
        return [
            'status' => TicketStatus::class,
            'priority' => TicketPriority::class,
            'closed_at' => 'datetime',
        ];
    }

    /**
     * Move the ticket to a new status, enforcing the allowed transitions.
     *
     * @throws InvalidTicketTransition
     */
    public function transitionTo(TicketStatus $to): void
    {
        if (! $this->status->canTransitionTo($to)) {
            throw new InvalidTicketTransition($this->status, $to);
        }

        $this->status = $to;

        if ($to === TicketStatus::Closed) {
            $this->closed_at = now();
        }

        $this->save();
    }

    public function scopeOwnedBy($query, User $user)
    {
        return $query->where('customer_id', $user->id);
    }

    public function scopeAssignedTo($query, User $user)
    {
        return $query->where('assigned_to', $user->id);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id');
    }

    public function assignedAgent(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(TicketCategory::class, 'category_id');
    }
}
