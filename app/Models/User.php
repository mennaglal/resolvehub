<?php

namespace App\Models;

use App\Enums\Role;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

// `role` is intentionally NOT mass-assignable: it must be set explicitly
// so a request payload can never promote a user to admin.
#[Fillable([
    'name',
    'email',
    'phone',
    'password',
    'locale',
])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements HasLocalePreference
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => Role::class,
        ];
    }

    public function hasRole(Role $role): bool
    {
        return $this->role === $role;
    }

    public function isCustomer(): bool
    {
        return $this->hasRole(Role::Customer);
    }

    public function isSupportAgent(): bool
    {
        return $this->hasRole(Role::SupportAgent);
    }

    public function isAdmin(): bool
    {
        return $this->hasRole(Role::Admin);
    }

    /**
     * The language this person's emails are written in. Laravel reads it when it
     * sends a notification to them (queued or not), so no call site has to care.
     */
    public function preferredLocale(): string
    {
        return $this->locale ?? config('app.locale');
    }

    /** Support agents and admins: everyone who works tickets. */
    public function scopeStaff($query)
    {
        return $query->whereIn('role', [Role::SupportAgent->value, Role::Admin->value]);
    }

    /** Support agents and admins: the people who can see internal notes. */
    public function isStaff(): bool
    {
        return $this->isSupportAgent() || $this->isAdmin();
    }

    public function ticketsAsCustomer(): HasMany
    {
        return $this->hasMany(Ticket::class, 'customer_id');
    }

    public function assignedTickets(): HasMany
    {
        return $this->hasMany(Ticket::class, 'assigned_to');
    }
}
