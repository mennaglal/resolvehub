<?php

namespace Database\Factories;

use App\Models\TicketCategory;
use App\Models\TicketCategoryTranslation;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TicketCategoryTranslation>
 */
class TicketCategoryTranslationFactory extends Factory
{
    public function definition(): array
    {
        return [
            'category_id' => TicketCategory::factory(),
            'locale' => 'en',
            'name' => fake()->words(2, true),
            'description' => fake()->sentence(),
        ];
    }
}
