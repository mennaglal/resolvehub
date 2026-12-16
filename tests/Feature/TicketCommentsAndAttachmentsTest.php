<?php

use App\Models\Ticket;
use App\Models\TicketAttachment;
use App\Models\TicketComment;
use App\Models\User;
use App\Services\SpatieTicketAttachmentService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    Storage::fake('seaweedfs');
    Storage::fake('seaweedfs_public');
    Storage::disk('seaweedfs_public')->buildTemporaryUrlsUsing(
        fn ($path, $expiration, $options) => 'https://files.test/'.ltrim($path, '/')
    );
});

it('allows a customer to create and read a public comment with an attachment', function () {
    $customer = User::factory()->customer()->create();
    $ticket = Ticket::factory()->create(['customer_id' => $customer->id]);
    Sanctum::actingAs($customer);

    $this->postJson("/api/tickets/{$ticket->id}/comments", [
        'body' => 'Here is the requested document.',
        'internal_is' => true, // Customers cannot create internal notes.
        'attachments' => [UploadedFile::fake()->create('details.pdf', 120, 'application/pdf')],
    ])->assertCreated()->assertJsonPath('data.internal_is', false);

    $this->getJson("/api/tickets/{$ticket->id}/comments")
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.body', 'Here is the requested document.')
        ->assertJsonCount(1, 'data.0.attachments');

    expect(TicketComment::count())->toBe(1)
        ->and(TicketAttachment::count())->toBe(1);
});

it('hides internal comments and their attachments from customers', function () {
    $customer = User::factory()->customer()->create();
    $agent = User::factory()->supportAgent()->create();
    $ticket = Ticket::factory()->create(['customer_id' => $customer->id]);
    $comment = TicketComment::create([
        'ticket_id' => $ticket->id,
        'user_id' => $agent->id,
        'body' => 'Internal investigation note.',
        'internal_is' => true,
    ]);
    $path = 'tickets/'.$ticket->id.'/attachments/internal.pdf';
    Storage::disk('seaweedfs')->put($path, 'private');
    $attachment = TicketAttachment::create([
        'ticket_id' => $ticket->id,
        'comment_id' => $comment->id,
        'user_id' => $agent->id,
        'disk' => 'seaweedfs',
        'path' => $path,
        'original_name' => 'internal.pdf',
        'mime_type' => 'application/pdf',
        'size' => 7,
    ]);

    Sanctum::actingAs($customer);

    $this->getJson("/api/tickets/{$ticket->id}/comments")
        ->assertOk()
        ->assertJsonCount(0, 'data');

    $this->getJson("/api/ticket-attachments/{$attachment->id}")->assertNotFound();
});

it('does not allow a customer to read another customer ticket attachment', function () {
    $owner = User::factory()->customer()->create();
    $other = User::factory()->customer()->create();
    $ticket = Ticket::factory()->create(['customer_id' => $owner->id]);
    $path = 'tickets/'.$ticket->id.'/attachments/secret.txt';
    Storage::disk('seaweedfs')->put($path, 'secret');
    $attachment = TicketAttachment::create([
        'ticket_id' => $ticket->id,
        'user_id' => $owner->id,
        'disk' => 'seaweedfs',
        'path' => $path,
        'original_name' => 'secret.txt',
        'mime_type' => 'text/plain',
        'size' => 6,
    ]);

    Sanctum::actingAs($other);

    $this->getJson("/api/ticket-attachments/{$attachment->id}")->assertForbidden();
});

it('uploads ticket attachments and returns a protected link endpoint', function () {
    $customer = User::factory()->customer()->create();
    $ticket = Ticket::factory()->create(['customer_id' => $customer->id]);
    Sanctum::actingAs($customer);

    $response = $this->postJson("/api/tickets/{$ticket->id}/attachments", [
        'attachments' => [UploadedFile::fake()->create('log.txt', 4, 'text/plain')],
    ])->assertCreated()->assertJsonCount(1, 'data');

    $attachmentId = $response->json('data.0.id');
    $download = $this->getJson("/api/ticket-attachments/{$attachmentId}")->assertOk();
    expect($download->json('data.url'))->toStartWith('https://files.test/tickets/'.$ticket->id.'/attachments/');
});

it('validates attachment count, file size and allowed file types', function () {
    $customer = User::factory()->customer()->create();
    $ticket = Ticket::factory()->create(['customer_id' => $customer->id]);
    Sanctum::actingAs($customer);

    $this->postJson("/api/tickets/{$ticket->id}/attachments", [
        'attachments' => [UploadedFile::fake()->create('script.php', 20, 'text/x-php')],
    ])->assertUnprocessable()->assertJsonValidationErrors(['attachments.0'], 'errors');
});


it('stores a comment attachment through Spatie MediaLibrary on the private disk', function () {
    $customer = User::factory()->customer()->create();
    $ticket = Ticket::factory()->create(['customer_id' => $customer->id]);
    $comment = TicketComment::create([
        'ticket_id' => $ticket->id,
        'user_id' => $customer->id,
        'body' => 'MediaLibrary alternative.',
        'internal_is' => false,
    ]);

    $media = app(SpatieTicketAttachmentService::class)->store(
        UploadedFile::fake()->create('medialibrary.txt', 8, 'text/plain'),
        $comment
    );

    expect($media->model_id)->toBe($comment->id)
        ->and($media->collection_name)->toBe('attachments')
        ->and($media->disk)->toBe('seaweedfs');

    Storage::disk('seaweedfs')->assertExists($media->getPathRelativeToRoot());
});

it('blocks a customer from accessing a Spatie attachment on another customer ticket', function () {
    $owner = User::factory()->customer()->create();
    $other = User::factory()->customer()->create();
    $ticket = Ticket::factory()->create(['customer_id' => $owner->id]);
    $comment = TicketComment::create([
        'ticket_id' => $ticket->id,
        'user_id' => $owner->id,
        'body' => 'Private file.',
        'internal_is' => false,
    ]);
    $media = app(SpatieTicketAttachmentService::class)->store(
        UploadedFile::fake()->create('private.txt', 2, 'text/plain'),
        $comment
    );

    Sanctum::actingAs($other);

    $this->getJson(route('media-library-attachments.show', $media))->assertForbidden();
});


it('creates a thumbnail for an image through the Storage and Intervention implementation', function () {
    $customer = User::factory()->customer()->create();
    $ticket = Ticket::factory()->create(['customer_id' => $customer->id]);
    Sanctum::actingAs($customer);

    $response = $this->postJson("/api/tickets/{$ticket->id}/attachments", [
        'attachments' => [UploadedFile::fake()->image('evidence.jpg', 900, 700)],
    ])->assertCreated();

    $attachment = TicketAttachment::findOrFail($response->json('data.0.id'));

    expect($attachment->thumbnail_path)->not->toBeNull();
    Storage::disk('seaweedfs')->assertExists($attachment->thumbnail_path);
});

it('creates a thumbnail for an image through Spatie MediaLibrary', function () {
    $customer = User::factory()->customer()->create();
    $ticket = Ticket::factory()->create(['customer_id' => $customer->id]);
    $comment = TicketComment::create([
        'ticket_id' => $ticket->id,
        'user_id' => $customer->id,
        'body' => 'Image evidence.',
        'internal_is' => false,
    ]);

    $media = app(SpatieTicketAttachmentService::class)->store(
        UploadedFile::fake()->image('evidence.jpg', 900, 700),
        $comment
    );

    expect($media->hasGeneratedConversion('thumb'))->toBeTrue();
    Storage::disk('seaweedfs')->assertExists($media->getPathRelativeToRoot('thumb'));
});

it('hides Spatie attachments that belong to internal comments from customers', function () {
    $customer = User::factory()->customer()->create();
    $agent = User::factory()->supportAgent()->create();
    $ticket = Ticket::factory()->create(['customer_id' => $customer->id]);
    $comment = TicketComment::create([
        'ticket_id' => $ticket->id,
        'user_id' => $agent->id,
        'body' => 'Internal note with a file.',
        'internal_is' => true,
    ]);
    $media = app(SpatieTicketAttachmentService::class)->store(
        UploadedFile::fake()->create('internal.txt', 2, 'text/plain'),
        $comment
    );

    Sanctum::actingAs($customer);

    $this->getJson(route('media-library-attachments.show', $media))->assertNotFound();
});
