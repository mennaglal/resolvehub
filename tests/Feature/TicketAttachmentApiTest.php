<?php

use App\Models\Attachment;
use App\Models\Ticket;
use App\Models\TicketComment;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

function disk()
{
    return Storage::disk(config('attachments.disk'));
}

function customerWithTicket(array $ticket = []): array
{
    $customer = User::factory()->customer()->create();

    return [$customer, Ticket::factory()->create(['customer_id' => $customer->id, ...$ticket])];
}

// ---------- uploading to a ticket ----------

it('requires authentication to upload', function () {
    $ticket = Ticket::factory()->create();

    $this->postJson("/api/tickets/{$ticket->id}/attachments")->assertUnauthorized();
});

it('stores an uploaded image privately under its ticket and makes a thumbnail', function () {
    [$customer, $ticket] = customerWithTicket();
    Sanctum::actingAs($customer);

    $response = $this->post("/api/tickets/{$ticket->id}/attachments", [
        'attachments' => [UploadedFile::fake()->image('Screenshot 2026.jpg', 1200, 800)],
    ], ['Accept' => 'application/json'])
        ->assertCreated()
        ->assertJsonPath('data.0.name', 'Screenshot 2026.jpg')
        ->assertJsonPath('data.0.mime_type', 'image/jpeg')
        ->assertJsonPath('data.0.is_image', true)
        ->assertJsonPath('data.0.uploaded_by', $customer->id);

    $attachment = Attachment::firstOrFail();

    // Original and thumbnail both exist on the private disk, under the ticket's folder.
    $original = $attachment->getPathRelativeToRoot();
    $thumbnail = $attachment->getPathRelativeToRoot('thumb');

    expect($original)->toStartWith("tickets/{$ticket->id}/{$attachment->uuid}/")
        ->and($attachment->file_name)->not->toContain('Screenshot');   // random stored name
    disk()->assertExists($original);
    disk()->assertExists($thumbnail);

    // The thumbnail really is small, and was made by the conversion.
    [$width, $height] = getimagesizefromstring(disk()->get($thumbnail));
    expect(max($width, $height))->toBeLessThanOrEqual(config('attachments.thumbnail.width'));

    expect($response->json('data.0.thumbnail_url'))->toBeString();
})->skip(! extension_loaded('gd'), 'The GD extension is needed to make thumbnails.');

it('does not make a thumbnail for a non-image file', function () {
    [$customer, $ticket] = customerWithTicket();
    Sanctum::actingAs($customer);

    $this->post("/api/tickets/{$ticket->id}/attachments", [
        'attachments' => [UploadedFile::fake()->create('invoice.pdf', 100, 'application/pdf')],
    ], ['Accept' => 'application/json'])
        ->assertCreated()
        ->assertJsonPath('data.0.is_image', false)
        ->assertJsonPath('data.0.thumbnail_url', null);

    disk()->assertExists(Attachment::firstOrFail()->getPathRelativeToRoot());
});

it('accepts several files in one request', function () {
    [$customer, $ticket] = customerWithTicket();
    Sanctum::actingAs($customer);

    $this->post("/api/tickets/{$ticket->id}/attachments", [
        'attachments' => [
            UploadedFile::fake()->create('a.pdf', 10, 'application/pdf'),
            UploadedFile::fake()->create('b.txt', 10, 'text/plain'),
        ],
    ], ['Accept' => 'application/json'])
        ->assertCreated()
        ->assertJsonCount(2, 'data');

    expect(Attachment::count())->toBe(2);
});

// ---------- validation: size and type ----------

it('rejects a file that is too large', function () {
    [$customer, $ticket] = customerWithTicket();
    Sanctum::actingAs($customer);

    $tooBig = config('attachments.max_size_kb') + 1;

    $this->post("/api/tickets/{$ticket->id}/attachments", [
        'attachments' => [UploadedFile::fake()->create('huge.pdf', $tooBig, 'application/pdf')],
    ], ['Accept' => 'application/json'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('attachments.0', 'errors');

    expect(Attachment::count())->toBe(0);
});

it('accepts a file exactly at the size limit', function () {
    [$customer, $ticket] = customerWithTicket();
    Sanctum::actingAs($customer);

    $this->post("/api/tickets/{$ticket->id}/attachments", [
        'attachments' => [UploadedFile::fake()->create('limit.pdf', config('attachments.max_size_kb'), 'application/pdf')],
    ], ['Accept' => 'application/json'])->assertCreated();
});

it('rejects file types that are not allowed', function (string $name, string $mime) {
    [$customer, $ticket] = customerWithTicket();
    Sanctum::actingAs($customer);

    $this->post("/api/tickets/{$ticket->id}/attachments", [
        'attachments' => [UploadedFile::fake()->create($name, 10, $mime)],
    ], ['Accept' => 'application/json'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('attachments.0', 'errors');

    expect(Attachment::count())->toBe(0);
})->with([
    'executable' => ['setup.exe', 'application/x-msdownload'],
    'html (can carry scripts)' => ['page.html', 'text/html'],
    'svg (can carry scripts)' => ['logo.svg', 'image/svg+xml'],
    'php' => ['shell.php', 'application/x-httpd-php'],
]);

/**
 * A real upload (not UploadedFile::fake(), which trusts the file NAME for the mime
 * type), so the server-side content sniffing is what gets tested.
 */
function realUpload(string $name, string $content): UploadedFile
{
    $path = tempnam(sys_get_temp_dir(), 'upl');
    file_put_contents($path, $content);

    return new UploadedFile($path, $name, null, null, true);
}

it('rejects a file whose real content does not match its extension', function () {
    [$customer, $ticket] = customerWithTicket();
    Sanctum::actingAs($customer);

    // An HTML page renamed to .png: the extension is fine, the content is not.
    $disguised = realUpload('photo.png', '<html><script>alert(1)</script></html>');

    $this->post("/api/tickets/{$ticket->id}/attachments", ['attachments' => [$disguised]], ['Accept' => 'application/json'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('attachments.0', 'errors');

    expect(Attachment::count())->toBe(0);
});

it('answers 422, not 500, and leaves no files behind for a corrupt image', function () {
    [$customer, $ticket] = customerWithTicket();
    Sanctum::actingAs($customer);

    // A valid PNG header followed by garbage: it passes the header check, so the
    // failure only happens when the thumbnail is made.
    $png = (function () {
        ob_start();
        imagepng(imagecreatetruecolor(200, 200));

        return ob_get_clean();
    })();
    $corrupt = realUpload('broken.png', substr($png, 0, 60).str_repeat("\x00", 200));

    $this->post("/api/tickets/{$ticket->id}/attachments", ['attachments' => [$corrupt]], ['Accept' => 'application/json'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('attachments', 'errors');

    expect(Attachment::count())->toBe(0)
        ->and(disk()->allFiles())->toBe([]);
})->skip(! extension_loaded('gd'), 'The GD extension is needed to make thumbnails.');

it('rejects more files than allowed per request', function () {
    [$customer, $ticket] = customerWithTicket();
    Sanctum::actingAs($customer);

    $files = collect(range(1, config('attachments.max_files') + 1))
        ->map(fn ($i) => UploadedFile::fake()->create("f{$i}.pdf", 1, 'application/pdf'))
        ->all();

    $this->post("/api/tickets/{$ticket->id}/attachments", ['attachments' => $files], ['Accept' => 'application/json'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('attachments', 'errors');
});

it('requires at least one file', function () {
    [$customer, $ticket] = customerWithTicket();
    Sanctum::actingAs($customer);

    $this->postJson("/api/tickets/{$ticket->id}/attachments", [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('attachments', 'errors');
});

// ---------- who may upload ----------

it('forbids uploading to someone else\'s ticket', function () {
    $ticket = Ticket::factory()->create();
    Sanctum::actingAs(User::factory()->customer()->create());

    $this->post("/api/tickets/{$ticket->id}/attachments", [
        'attachments' => [UploadedFile::fake()->create('a.pdf', 1, 'application/pdf')],
    ], ['Accept' => 'application/json'])->assertForbidden();

    expect(Attachment::count())->toBe(0);
});

it('forbids uploading to a closed ticket', function () {
    [$customer, $ticket] = customerWithTicket(['status' => 'closed']);
    Sanctum::actingAs($customer);

    $this->post("/api/tickets/{$ticket->id}/attachments", [
        'attachments' => [UploadedFile::fake()->create('a.pdf', 1, 'application/pdf')],
    ], ['Accept' => 'application/json'])->assertForbidden();
});

it('lets the assigned agent upload to a ticket', function () {
    $agent = User::factory()->supportAgent()->create();
    $ticket = Ticket::factory()->assignedTo($agent)->create();
    Sanctum::actingAs($agent);

    $this->post("/api/tickets/{$ticket->id}/attachments", [
        'attachments' => [UploadedFile::fake()->create('fix.pdf', 1, 'application/pdf')],
    ], ['Accept' => 'application/json'])->assertCreated();
});

// ---------- attachments on comments ----------

it('attaches files to a comment in the same request', function () {
    [$customer, $ticket] = customerWithTicket();
    Sanctum::actingAs($customer);

    $this->post("/api/tickets/{$ticket->id}/comments", [
        'body' => 'See the attached photo',
        'attachments' => [UploadedFile::fake()->image('broken.png', 600, 400)],
    ], ['Accept' => 'application/json'])
        ->assertCreated()
        ->assertJsonCount(1, 'data.attachments')
        ->assertJsonPath('data.attachments.0.name', 'broken.png');

    $comment = TicketComment::firstOrFail();
    $attachment = $comment->getFirstMedia('attachments');

    expect($attachment->getPathRelativeToRoot())->toStartWith("tickets/{$ticket->id}/");
    disk()->assertExists($attachment->getPathRelativeToRoot());
})->skip(! extension_loaded('gd'), 'The GD extension is needed to make thumbnails.');

it('saves nothing when one of the comment\'s files is invalid', function () {
    [$customer, $ticket] = customerWithTicket();
    Sanctum::actingAs($customer);

    $this->post("/api/tickets/{$ticket->id}/comments", [
        'body' => 'with a bad file',
        'attachments' => [UploadedFile::fake()->create('virus.exe', 1, 'application/x-msdownload')],
    ], ['Accept' => 'application/json'])->assertUnprocessable();

    expect(TicketComment::count())->toBe(0)->and(Attachment::count())->toBe(0);
});

it('does not list files of internal notes to the customer', function () {
    [$customer, $ticket] = customerWithTicket();
    $agent = User::factory()->supportAgent()->create();
    $ticket->update(['assigned_to' => $agent->id]);

    Sanctum::actingAs($agent);
    $this->post("/api/tickets/{$ticket->id}/comments", [
        'body' => 'internal with file', 'is_internal' => true,
        'attachments' => [UploadedFile::fake()->create('secret-contract.pdf', 5, 'application/pdf')],
    ], ['Accept' => 'application/json'])->assertCreated();

    Sanctum::actingAs($customer);
    $this->getJson("/api/tickets/{$ticket->id}/comments")
        ->assertOk()
        ->assertJsonCount(0, 'data')
        ->assertJsonMissing(['name' => 'secret-contract.pdf']);
});

// ---------- opening a file: access control + temporary URLs ----------

it('gives the ticket owner a temporary link, and another customer a 403', function () {
    [$customer, $ticket] = customerWithTicket();
    $attachment = $ticket->addMedia(UploadedFile::fake()->create('doc.pdf', 5, 'application/pdf'))
        ->withCustomProperties(['ticket_id' => $ticket->id, 'original_name' => 'doc.pdf'])
        ->toMediaCollection('attachments');

    Sanctum::actingAs($customer);
    $this->getJson("/api/attachments/{$attachment->id}")
        ->assertOk()
        ->assertJsonPath('data.id', $attachment->id)
        ->assertJsonPath('data.url_expires_in', config('attachments.url_ttl_minutes') * 60)
        ->assertJsonStructure(['data' => ['url', 'thumbnail_url']]);

    // Another customer cannot open it, whatever its id.
    Sanctum::actingAs(User::factory()->customer()->create());
    $this->getJson("/api/attachments/{$attachment->id}")->assertForbidden();
});

it('blocks an unrelated agent but lets the assigned agent and admins open a file', function () {
    $assigned = User::factory()->supportAgent()->create();
    $ticket = Ticket::factory()->assignedTo($assigned)->create();
    $attachment = $ticket->addMedia(UploadedFile::fake()->create('doc.pdf', 5, 'application/pdf'))
        ->withCustomProperties(['ticket_id' => $ticket->id])
        ->toMediaCollection('attachments');

    Sanctum::actingAs(User::factory()->supportAgent()->create());
    $this->getJson("/api/attachments/{$attachment->id}")->assertForbidden();

    Sanctum::actingAs($assigned);
    $this->getJson("/api/attachments/{$attachment->id}")->assertOk();

    Sanctum::actingAs(User::factory()->admin()->create());
    $this->getJson("/api/attachments/{$attachment->id}")->assertOk();
});

it('keeps a file of an internal note away from the customer even though they own the ticket', function () {
    [$customer, $ticket] = customerWithTicket();
    $comment = TicketComment::factory()->for($ticket)->internal()->create();
    $attachment = $comment->addMedia(UploadedFile::fake()->create('internal.pdf', 5, 'application/pdf'))
        ->withCustomProperties(['ticket_id' => $ticket->id])
        ->toMediaCollection('attachments');

    Sanctum::actingAs($customer);
    $this->getJson("/api/attachments/{$attachment->id}")->assertForbidden();

    Sanctum::actingAs(User::factory()->admin()->create());
    $this->getJson("/api/attachments/{$attachment->id}")->assertOk();
});

it('requires authentication to open a file', function () {
    $ticket = Ticket::factory()->create();
    $attachment = $ticket->addMedia(UploadedFile::fake()->create('doc.pdf', 5, 'application/pdf'))
        ->withCustomProperties(['ticket_id' => $ticket->id])
        ->toMediaCollection('attachments');

    $this->getJson("/api/attachments/{$attachment->id}")->assertUnauthorized();
});

it('returns 404 for an attachment that does not exist', function () {
    Sanctum::actingAs(User::factory()->admin()->create());

    $this->getJson('/api/attachments/999999')->assertNotFound();
});

it('lists only the ticket\'s own files, to people who may see the ticket', function () {
    [$customer, $ticket] = customerWithTicket();
    $ticket->addMedia(UploadedFile::fake()->create('one.pdf', 5, 'application/pdf'))
        ->withCustomProperties(['ticket_id' => $ticket->id])
        ->toMediaCollection('attachments');

    Sanctum::actingAs($customer);
    $this->getJson("/api/tickets/{$ticket->id}/attachments")->assertOk()->assertJsonCount(1, 'data');

    Sanctum::actingAs(User::factory()->customer()->create());
    $this->getJson("/api/tickets/{$ticket->id}/attachments")->assertForbidden();
});

// ---------- cleanup ----------

it('removes the files from storage when the ticket is deleted', function () {
    $ticket = Ticket::factory()->create();
    $comment = TicketComment::factory()->for($ticket)->create();

    $onTicket = $ticket->addMedia(UploadedFile::fake()->create('t.pdf', 5, 'application/pdf'))
        ->withCustomProperties(['ticket_id' => $ticket->id])->toMediaCollection('attachments');
    $onComment = $comment->addMedia(UploadedFile::fake()->create('c.pdf', 5, 'application/pdf'))
        ->withCustomProperties(['ticket_id' => $ticket->id])->toMediaCollection('attachments');

    $paths = [$onTicket->getPathRelativeToRoot(), $onComment->getPathRelativeToRoot()];
    foreach ($paths as $path) {
        disk()->assertExists($path);
    }

    Sanctum::actingAs(User::factory()->admin()->create());
    $this->deleteJson("/api/tickets/{$ticket->id}")->assertOk();

    foreach ($paths as $path) {
        disk()->assertMissing($path);
    }
    expect(Attachment::count())->toBe(0)->and(TicketComment::count())->toBe(0);
});
