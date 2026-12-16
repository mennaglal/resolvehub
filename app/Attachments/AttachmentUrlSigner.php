<?php

namespace App\Attachments;

use App\Models\Attachment;
use Illuminate\Filesystem\FilesystemManager;
use Symfony\Component\HttpFoundation\HeaderUtils;

/**
 * Turns an attachment into a short-lived link.
 *
 * The bucket is private, so the only way a browser can fetch a file is through
 * one of these links, and the API only issues them after authorizing the user.
 */
class AttachmentUrlSigner
{
    public const THUMBNAIL = 'thumb';

    public function __construct(private readonly FilesystemManager $storage) {}

    public function ttlMinutes(): int
    {
        return config('attachments.url_ttl_minutes');
    }

    /** Link that downloads the file under its original name. */
    public function download(Attachment $attachment): string
    {
        return $this->sign($attachment, '', [
            'ResponseContentType' => $attachment->mime_type ?? 'application/octet-stream',
            'ResponseContentDisposition' => HeaderUtils::makeDisposition(
                HeaderUtils::DISPOSITION_ATTACHMENT,
                $attachment->originalName(),
                $this->asciiFallback($attachment->originalName()),
            ),
        ]);
    }

    /** Link that shows the thumbnail inline, or null when there is none (yet). */
    public function thumbnail(Attachment $attachment): ?string
    {
        if (! $attachment->hasGeneratedConversion(self::THUMBNAIL)) {
            return null;
        }

        return $this->sign($attachment, self::THUMBNAIL, [
            'ResponseContentDisposition' => 'inline',
        ]);
    }

    private function sign(Attachment $attachment, string $conversion, array $options): string
    {
        // Same bucket, possibly a different endpoint (see config/filesystems.php).
        $disk = $this->storage->disk(config('attachments.signing_disk') ?? $attachment->disk);

        return $disk->temporaryUrl(
            $attachment->getPathRelativeToRoot($conversion),
            now()->addMinutes($this->ttlMinutes()),
            $options,
        );
    }

    /** Header values must be plain ASCII; browsers use the UTF-8 name when present. */
    private function asciiFallback(string $name): string
    {
        // One underscore per character; /u fails on invalid UTF-8, so fall back to per byte.
        $ascii = preg_replace('/[^\x20-\x7e]/u', '_', $name)
            ?? preg_replace('/[^\x20-\x7e]/', '_', $name);

        return str_replace(['%', '"', '\\'], '_', $ascii);
    }
}
