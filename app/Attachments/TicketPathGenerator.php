<?php

namespace App\Attachments;

use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Spatie\MediaLibrary\Support\PathGenerator\PathGenerator;

/**
 * Stores every file under its ticket:
 *
 *   tickets/{ticket_id}/{media uuid}/{file}
 *   tickets/{ticket_id}/{media uuid}/conversions/{file}-thumb.jpg
 *
 * Grouping by ticket makes it easy to find, audit or purge a ticket's files in the
 * bucket, and the uuid folder keeps two uploads of "photo.jpg" from colliding.
 */
class TicketPathGenerator implements PathGenerator
{
    public function getPath(Media $media): string
    {
        return $this->base($media).'/';
    }

    public function getPathForConversions(Media $media): string
    {
        return $this->base($media).'/conversions/';
    }

    public function getPathForResponsiveImages(Media $media): string
    {
        return $this->base($media).'/responsive-images/';
    }

    private function base(Media $media): string
    {
        // `ticket_id` is saved as custom property at upload time (AttachmentUploader).
        // Reading it from there avoids loading the owner model for every file, which
        // would be one extra query per attachment whenever a list is rendered.
        $ticketId = $media->getCustomProperty('ticket_id', 'orphan');

        return "tickets/{$ticketId}/{$media->uuid}";
    }
}
