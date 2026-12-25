<?php

namespace App\Models;

use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Events\TicketAssigned;
use App\Events\TicketStatusChanged;
use App\Exceptions\InvalidTicketTransition;
use App\Models\Concerns\HasAttachments;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\MediaLibrary\HasMedia;

class Ticket extends Model implements HasMedia
{
    use HasAttachments, HasFactory;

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
            'last_reminded_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // The database cascade would drop the comment rows but never fire model
        // events, which would leave their files behind in storage. Deleting the
        // comments through Eloquent lets Medialibrary remove each file too.
        static::deleting(function (Ticket $ticket) {
            $ticket->comments()->get()->each->delete();
        });
    }

    /**
     * Move the ticket to a new status, enforcing the allowed transitions.
     *
     * @param  User|null  $by  who made the change; null means the system (auto-close)
     *
     * @throws InvalidTicketTransition
     */
    public function transitionTo(TicketStatus $to, ?User $by = null): void
    {
        if (! $this->status->canTransitionTo($to)) {
            throw new InvalidTicketTransition($this->status, $to);
        }

        $from = $this->status;
        $this->status = $to;

        if ($to === TicketStatus::Closed) {
            $this->closed_at = now();
        }

        $this->save();

        TicketStatusChanged::dispatch($this, $from, $to, $by);
    }

    /** Give the ticket to an agent. Does nothing (and sends nothing) if they already own it. */
    public function assignTo(User $agent, ?User $by = null): void
    {
        if ($this->assigned_to === $agent->id) {
            return;
        }

        $this->update(['assigned_to' => $agent->id]);

        TicketAssigned::dispatch($this, $agent, $by);
    }

    /**
     * Atomically take an unassigned ticket.
     *
     * A single conditional UPDATE decides the winner, so two agents clicking
     * "claim" at the same moment can never both succeed.
     */
    public function claimBy(User $agent): bool
    {
        $claimed = static::query()
            ->whereKey($this->getKey())
            ->whereNull('assigned_to')
            ->where('status', '!=', TicketStatus::Closed->value)
            ->update(['assigned_to' => $agent->id, 'updated_at' => now()]) === 1;

        if ($claimed) {
            $this->refresh();

            TicketAssigned::dispatch($this, $agent, $agent);
        }

        return $claimed;
    }

    public function scopeUnassigned($query)
    {
        return $query
            ->whereNull('assigned_to')
            ->where('status', '!=', TicketStatus::Closed->value);
    }

    /** Most urgent first, then oldest first (FIFO inside each priority). */
    public function scopeQueueOrder($query)
    {
        $cases = collect(TicketPriority::cases())
            ->reverse()
            ->values()
            ->map(fn (TicketPriority $priority, int $rank) => "WHEN '{$priority->value}' THEN {$rank}")
            ->implode(' ');

        return $query
            ->orderByRaw("CASE priority {$cases} ELSE 99 END")
            ->oldest();
    }

    /** Tickets that are still being worked on (not yet resolved or closed). */
    public function scopeActive($query)
    {
        return $query->whereIn('status', [TicketStatus::Open->value, TicketStatus::InProgress->value]);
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

    public function comments(): HasMany
    {
        return $this->hasMany(TicketComment::class);
    }
}
