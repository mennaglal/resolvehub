<?php

use App\Models\Ticket;
use App\Models\TicketCategory;
use App\Models\User;
use Illuminate\Support\Collection;
use Laravel\Sanctum\Sanctum;
use Symfony\Component\Mime\Email;

/*
| These tests do NOT fake notifications: the whole chain runs (request -> event ->
| listener -> queued notification -> mail) with the queue on `sync` and the mailer
| on `array`, so every email that "would be sent" can be read back and checked.
*/

/** @return Collection<int, Email> */
function sentEmails(): Collection
{
    return collect(app('mail.manager')->mailer()->getSymfonyTransport()->messages())
        ->map(fn ($sent) => $sent->getOriginalMessage());
}

function emailTo(User $user): ?Email
{
    return sentEmails()->first(fn (Email $mail) => $mail->getTo()[0]->getAddress() === $user->email);
}

function openTicketAs(User $customer): void
{
    Sanctum::actingAs($customer);

    test()->postJson('/api/tickets', [
        'category_id' => ticketCategoryId(),
        'subject' => 'Printer on fire',
        'description' => 'Smoke everywhere.',
        'priority' => 'urgent',
    ])->assertCreated();
}

it('sends the confirmation in English to an English customer', function () {
    $customer = User::factory()->customer()->create(['locale' => 'en']);

    openTicketAs($customer);

    $mail = emailTo($customer);

    expect($mail)->not->toBeNull()
        ->and($mail->getSubject())->toStartWith('We received your ticket #')
        ->and($mail->getHtmlBody())->toContain('Hello '.$customer->name)
        ->and($mail->getHtmlBody())->toContain('View ticket')
        ->and($mail->getHtmlBody())->toContain('Urgent')
        ->and($mail->getHtmlBody())->toContain('dir="ltr"');
});

it('sends the same email in Arabic, right-to-left, to an Arabic customer', function () {
    $customer = User::factory()->customer()->create(['locale' => 'ar']);

    openTicketAs($customer);

    $mail = emailTo($customer);

    expect($mail)->not->toBeNull()
        ->and($mail->getSubject())->toStartWith('استلمنا تذكرتك رقم')
        ->and($mail->getHtmlBody())->toContain('مرحبًا '.$customer->name)
        ->and($mail->getHtmlBody())->toContain('عرض التذكرة')
        ->and($mail->getHtmlBody())->toContain('عاجلة')
        ->and($mail->getHtmlBody())->toContain('dir="rtl"')
        ->and($mail->getHtmlBody())->toContain('جميع الحقوق محفوظة');
});

it('writes each recipient\'s email in that recipient\'s own language', function () {
    // One request, three people, three languages.
    $customer = User::factory()->customer()->create(['locale' => 'ar']);
    $arabicAgent = User::factory()->supportAgent()->create(['locale' => 'ar']);
    $englishAdmin = User::factory()->admin()->create(['locale' => 'en']);

    openTicketAs($customer);

    expect(emailTo($customer)->getSubject())->toStartWith('استلمنا تذكرتك')
        ->and(emailTo($arabicAgent)->getSubject())->toStartWith('تذكرة جديدة رقم')
        ->and(emailTo($englishAdmin)->getSubject())->toStartWith('New ticket #');
});

it('does not leak the language of one email into the application afterwards', function () {
    $customer = User::factory()->customer()->create(['locale' => 'ar']);

    openTicketAs($customer);

    expect(app()->getLocale())->toBe('en');
});

it('uses the category name in the recipient\'s language', function () {
    $customer = User::factory()->customer()->create(['locale' => 'ar']);
    $english = User::factory()->supportAgent()->create(['locale' => 'en']);
    $categoryId = TicketCategory::factory()->withTranslations('Billing', 'الفواتير')->create()->id;

    Sanctum::actingAs($customer);
    $this->postJson('/api/tickets', ['category_id' => $categoryId, 'subject' => 's', 'description' => 'd'])->assertCreated();

    expect(emailTo($english)->getHtmlBody())->toContain('Billing')
        ->and(emailTo($english)->getHtmlBody())->not->toContain('الفواتير');
});

it('emails the customer a translated status change', function () {
    $customer = User::factory()->customer()->create(['locale' => 'ar']);
    $agent = User::factory()->supportAgent()->create();
    $ticket = Ticket::factory()->assignedTo($agent)->create(['customer_id' => $customer->id]);

    Sanctum::actingAs($agent);
    $this->patchJson("/api/tickets/{$ticket->id}/status", ['status' => 'resolved'])->assertUnprocessable(); // open -> resolved is not allowed
    $this->patchJson("/api/tickets/{$ticket->id}/status", ['status' => 'in_progress'])->assertOk();

    $mail = emailTo($customer);

    expect($mail->getSubject())->toContain('قيد المعالجة')
        ->and($mail->getHtmlBody())->toContain('مفتوحة')
        ->and($mail->getHtmlBody())->toContain('قيد المعالجة');
});

it('shows a customer\'s reply to the agent and escapes any HTML in it', function () {
    $customer = User::factory()->customer()->create();
    $agent = User::factory()->supportAgent()->create(['locale' => 'en']);
    $ticket = Ticket::factory()->assignedTo($agent)->create(['customer_id' => $customer->id]);

    Sanctum::actingAs($customer);
    $this->postJson("/api/tickets/{$ticket->id}/comments", [
        'body' => "Please help <script>alert('xss')</script>\nsecond line",
    ])->assertCreated();

    $mail = emailTo($agent);

    expect($mail->getSubject())->toBe("New reply on ticket #{$ticket->id}")
        ->and($mail->getHtmlBody())->toContain('Please help')
        ->and($mail->getHtmlBody())->not->toContain("<script>alert('xss')</script>");
});

it('never puts an internal note in any email', function () {
    $customer = User::factory()->customer()->create();
    $agent = User::factory()->supportAgent()->create();
    $ticket = Ticket::factory()->assignedTo($agent)->create(['customer_id' => $customer->id]);

    Sanctum::actingAs($agent);
    $this->postJson("/api/tickets/{$ticket->id}/comments", ['body' => 'TOP-SECRET-NOTE', 'is_internal' => true])
        ->assertCreated();

    expect(sentEmails())->toBeEmpty();
});

it('links the button to the frontend ticket page', function () {
    config(['tickets.frontend_url' => 'https://app.example.com/']);
    $customer = User::factory()->customer()->create();

    openTicketAs($customer);

    expect(emailTo($customer)->getHtmlBody())->toMatch('#href="https://app\.example\.com/tickets/\d+"#');
});
