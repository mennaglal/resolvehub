<?php

namespace App\Models\Concerns;

use App\Models\Attachment;
use Spatie\Image\Enums\Fit;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Gives a model (Ticket, TicketComment) a private `attachments` collection with
 * an automatic `thumb` conversion for images. Models using it must implement
 * Spatie\MediaLibrary\HasMedia.
 */
trait HasAttachments
{
    use InteractsWithMedia;

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection(Attachment::COLLECTION)
            ->useDisk(config('attachments.disk'));
    }

    public function registerMediaConversions(?Media $media = null): void
    {
        $this->addMediaConversion('thumb')
            ->performOnCollections(Attachment::COLLECTION)
            ->fit(Fit::Crop, config('attachments.thumbnail.width'), config('attachments.thumbnail.height'))
            ->quality(config('attachments.thumbnail.quality'))
            // Made during the upload request so the thumbnail is there right away.
            // Once queues arrive (roadmap phase 3) drop nonQueued() to do it in a job.
            ->nonQueued();
    }
}
