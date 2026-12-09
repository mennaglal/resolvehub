<?php

namespace Database\Factories;

use App\Models\TicketCategory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TicketCategory>
 */
class TicketCategoryFactory extends Factory
{
    public function definition(): array
    {
        return [
            'slug' => fake()->unique()->slug(2),
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['is_active' => false]);
    }

    /**
     * Create the English and Arabic translations after the category is created.
     */
    public function withTranslations(?string $en = null, ?string $ar = null): static
    {
        return $this->afterCreating(function (TicketCategory $category) use ($en, $ar) {
            $category->translations()->createMany([
                [
                    'locale' => 'en',
                    'name' => $en ?? fake()->words(2, true),
                    'description' => fake()->sentence(),
                ],
                [
                    'locale' => 'ar',
                    'name' => $ar ?? fake()->words(2, true),
                    'description' => fake()->sentence(),
                ],
            ]);
        });
    }
}
