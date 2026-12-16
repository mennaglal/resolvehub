<?php

use App\Attachments\AttachmentUrlSigner;
use App\Models\Ticket;
use Illuminate\Http\UploadedFile;

/** Sign with a real S3 client pointed at the browser-reachable endpoint (no request is sent). */
function useSigningDisk(): void
{
    config([
        'filesystems.disks.attachments_signer' => [
            'driver' => 's3',
            'key' => 'test-key',
            'secret' => 'test-secret',
            'region' => 'us-east-1',
            'bucket' => 'resolvehub',
            'endpoint' => 'http://localhost:8333',
            'use_path_style_endpoint' => true,
            'throw' => true,
        ],
        'attachments.signing_disk' => 'attachments_signer',
        'attachments.url_ttl_minutes' => 5,
    ]);
}

it('signs a temporary link for the browser-reachable endpoint, without any network call', function () {
    // Like Docker: the app would talk to http://seaweedfs:8333, but the link handed
    // to the browser must point at http://localhost:8333 and be signed for THAT host.
    useSigningDisk();

    $ticket = Ticket::factory()->create();
    $attachment = $ticket->addMedia(UploadedFile::fake()->create('My Report.pdf', 5, 'application/pdf'))
        ->withCustomProperties(['ticket_id' => $ticket->id, 'original_name' => 'My Report.pdf'])
        ->toMediaCollection('attachments');

    $url = app(AttachmentUrlSigner::class)->download($attachment);
    $parts = parse_url($url);
    parse_str($parts['query'], $query);

    expect($parts['scheme'].'://'.$parts['host'].':'.$parts['port'])->toBe('http://localhost:8333')
        ->and($parts['path'])->toStartWith("/resolvehub/tickets/{$ticket->id}/{$attachment->uuid}/")
        ->and($query)->toHaveKeys(['X-Amz-Signature', 'X-Amz-Expires', 'X-Amz-Credential'])
        ->and($query['X-Amz-Expires'])->toBe('300')                       // 5 minutes
        ->and($query['response-content-disposition'])->toContain('attachment')
        ->and($query['response-content-disposition'])->toContain('My Report.pdf');
});

it('has no thumbnail link when no thumbnail was generated', function () {
    $ticket = Ticket::factory()->create();
    $attachment = $ticket->addMedia(UploadedFile::fake()->create('a.pdf', 5, 'application/pdf'))
        ->withCustomProperties(['ticket_id' => $ticket->id])
        ->toMediaCollection('attachments');

    expect(app(AttachmentUrlSigner::class)->thumbnail($attachment))->toBeNull();
});

it('does not break the header for file names with non-ASCII characters', function () {
    useSigningDisk();

    $ticket = Ticket::factory()->create();
    $attachment = $ticket->addMedia(UploadedFile::fake()->create('تقرير.pdf', 5, 'application/pdf'))
        ->withCustomProperties(['ticket_id' => $ticket->id, 'original_name' => 'تقرير.pdf'])
        ->toMediaCollection('attachments');

    $url = app(AttachmentUrlSigner::class)->download($attachment);
    parse_str(parse_url($url, PHP_URL_QUERY), $query);

    $disposition = $query['response-content-disposition'];

    expect($disposition)->toStartWith('attachment')
        ->and($disposition)->toContain('filename=_____.pdf')                 // plain-ASCII fallback
        ->and($disposition)->toContain("filename*=utf-8''".rawurlencode('تقرير.pdf'));  // real name, UTF-8
});
