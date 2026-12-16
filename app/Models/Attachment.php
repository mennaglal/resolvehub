<?php

namespace App\Models;

use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * A file attached to a ticket or to a ticket comment.
 *
 * This is Spatie Medialibrary's Media model (the `media` table) with a few
 * helpers on top; config/media-library.php points `media_model` at this class.
 */
class Attachment extends Media
{
    public const COLLECTION = 'attachments';

    /** The ticket this file ultimately belongs to (directly, or through a comment). */
    public function ticket(): ?Ticket
    {
        $owner = $this->loadMissing('model')->model;

        return match (true) {
            $owner instanceof Ticket => $owner,
            $owner instanceof TicketComment => $owner->loadMissing('ticket')->ticket,
            default => null,
        };
    }

    /** True when the file was attached to an internal (staff-only) comment. */
    public function isInternal(): bool
    {
        $owner = $this->loadMissing('model')->model;

        return $owner instanceof TicketComment && $owner->is_internal;
    }

    public function uploadedById(): ?int
    {
        return $this->getCustomProperty('uploaded_by');
    }

    /** The file name the user uploaded (the stored name is a random UUID). */
    public function originalName(): string
    {
        return $this->getCustomProperty('original_name', $this->file_name);
    }
}
