<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TicketCategory extends Model
{
    use HasFactory;

    protected $fillable = [
        'slug',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function translations(): HasMany
    {
        return $this->hasMany(TicketCategoryTranslation::class, 'category_id');
    }

    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class, 'category_id');
    }

    /**
     * Localized category name with fallback:
     * requested locale -> app fallback locale -> any available translation.
     *
     * Uses the loaded `translations` relation, so eager load it
     * (with('category.translations')) to avoid N+1 queries.
     */
    public function nameFor(?string $locale = null): ?string
    {
        $locale ??= app()->getLocale();

        $translations = $this->translations->keyBy('locale');

        return ($translations->get($locale)
            ?? $translations->get(config('app.fallback_locale'))
            ?? $translations->first())?->name;
    }
}
