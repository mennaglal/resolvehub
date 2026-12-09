<?php

use App\Models\TicketCategory;

it('falls back to the fallback locale, then to any translation', function () {
    $category = TicketCategory::factory()->create();
    $category->translations()->create(['locale' => 'en', 'name' => 'Billing']);

    $category->load('translations');
    expect($category->nameFor('ar'))->toBe('Billing');

    $onlyArabic = TicketCategory::factory()->create();
    $onlyArabic->translations()->create(['locale' => 'ar', 'name' => 'الفواتير']);

    $onlyArabic->load('translations');
    expect($onlyArabic->nameFor('en'))->toBe('الفواتير');
});

it('returns null when a category has no translations', function () {
    $category = TicketCategory::factory()->create()->load('translations');

    expect($category->nameFor('en'))->toBeNull();
});
