<?php

use App\Models\Ticket;
use App\Models\TicketCategory;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;

it('requires authentication to list tickets', function () {
    $this->getJson('/api/tickets')->assertUnauthorized();
});

it('lists only the customer\'s own tickets', function () {
    $customer = User::factory()->customer()->create();
    Ticket::factory()->count(2)->create(['customer_id' => $customer->id]);
    Ticket::factory()->count(3)->create();

    Sanctum::actingAs($customer);

    $this->getJson('/api/tickets')
        ->assertOk()
        ->assertJsonPath('meta.total', 2)
        ->assertJsonCount(2, 'data');
});

it('lists only tickets assigned to the support agent', function () {
    $agent = User::factory()->supportAgent()->create();
    Ticket::factory()->count(2)->assignedTo($agent)->create();
    Ticket::factory()->count(3)->create();

    Sanctum::actingAs($agent);

    $this->getJson('/api/tickets')
        ->assertOk()
        ->assertJsonPath('meta.total', 2);
});

it('lists every ticket for an admin', function () {
    Ticket::factory()->count(4)->create();

    Sanctum::actingAs(User::factory()->admin()->create());

    $this->getJson('/api/tickets')
        ->assertOk()
        ->assertJsonPath('meta.total', 4);
});

it('returns the localized category name', function () {
    $customer = User::factory()->customer()->create();
    $category = TicketCategory::factory()->withTranslations('Billing', 'الفواتير')->create();
    Ticket::factory()->create([
        'customer_id' => $customer->id,
        'category_id' => $category->id,
    ]);

    Sanctum::actingAs($customer);

    app()->setLocale('en');
    $this->getJson('/api/tickets')->assertJsonPath('data.0.category.name', 'Billing');

    app()->setLocale('ar');
    $this->getJson('/api/tickets')->assertJsonPath('data.0.category.name', 'الفواتير');
});

it('does not run extra queries per ticket when listing', function () {
    $customer = User::factory()->customer()->create();
    Ticket::factory()->count(10)->create(['customer_id' => $customer->id]);

    Sanctum::actingAs($customer);

    DB::enableQueryLog();
    $this->getJson('/api/tickets')->assertOk();
    $queries = count(DB::getQueryLog());

    // Fixed number of queries regardless of ticket count (no N+1).
    expect($queries)->toBeLessThanOrEqual(10);
});

it('lets a customer create a ticket with defaults', function () {
    $customer = User::factory()->customer()->create();
    $category = TicketCategory::factory()->withTranslations('Technical', 'تقني')->create();

    Sanctum::actingAs($customer);

    $this->postJson('/api/tickets', [
        'category_id' => $category->id,
        'subject' => 'Cannot log in',
        'description' => 'I get an error when I try to log in.',
    ])->assertCreated()
        ->assertJsonPath('data.subject', 'Cannot log in')
        ->assertJsonPath('data.status', 'open')
        ->assertJsonPath('data.priority', 'medium')
        ->assertJsonPath('data.customer.id', $customer->id)
        ->assertJsonPath('data.assigned_agent', null)
        ->assertJsonPath('data.category.name', 'Technical');

    $this->assertDatabaseHas('tickets', [
        'customer_id' => $customer->id,
        'subject' => 'Cannot log in',
    ]);
});

it('ignores customer_id and status sent by the client', function () {
    $customer = User::factory()->customer()->create();
    $other = User::factory()->customer()->create();
    $category = TicketCategory::factory()->withTranslations()->create();

    Sanctum::actingAs($customer);

    $this->postJson('/api/tickets', [
        'category_id' => $category->id,
        'subject' => 'Hello',
        'description' => 'Body',
        'customer_id' => $other->id,
        'status' => 'closed',
    ])->assertCreated()
        ->assertJsonPath('data.customer.id', $customer->id)
        ->assertJsonPath('data.status', 'open');
});

it('validates ticket creation input', function () {
    Sanctum::actingAs(User::factory()->customer()->create());

    $this->postJson('/api/tickets', [
        'category_id' => 999999,
        'subject' => '',
        'priority' => 'extreme',
    ])->assertUnprocessable()
        ->assertJsonValidationErrors(['category_id', 'subject', 'description', 'priority'], 'errors');
});

it('rejects inactive categories', function () {
    $category = TicketCategory::factory()->inactive()->withTranslations()->create();

    Sanctum::actingAs(User::factory()->customer()->create());

    $this->postJson('/api/tickets', [
        'category_id' => $category->id,
        'subject' => 'Hi',
        'description' => 'Body',
    ])->assertUnprocessable();
});

it('forbids a support agent from creating tickets', function () {
    $category = TicketCategory::factory()->withTranslations()->create();

    Sanctum::actingAs(User::factory()->supportAgent()->create());

    $this->postJson('/api/tickets', [
        'category_id' => $category->id,
        'subject' => 'Hi',
        'description' => 'Body',
    ])->assertForbidden();
});
