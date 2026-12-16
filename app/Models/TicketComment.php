<?php

namespace App\Models;

use App\Models\Concerns\HasAttachments;
use Database\Factories\TicketCommentFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\MediaLibrary\HasMedia;

class TicketComment extends Model implements HasMedia
{
    /** @use HasFactory<TicketCommentFactory> */
    use HasAttachments, HasFactory;

    // `user_id`, `ticket_id` and `is_internal` are set explicitly by the controller
    // after authorization, so a request payload can never forge them.
    protected $fillable = [
        'ticket_id',
        'user_id',
        'body',
        'is_internal',
    ];

    protected function casts(): array
    {
        return [
            'is_internal' => 'boolean',
        ];
    }

    /** Customers only ever see public comments; staff see everything. */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $user->isStaff()
            ? $query
            : $query->where('is_internal', false);
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
