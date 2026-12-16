<?php

namespace App\Attachments;

use Intervention\Image\ImageManager;

class InterventionThumbnailer implements Thumbnailer
{
    public function __construct(private readonly ImageManager $images) {}

    public function name(): string
    {
        return 'intervention/image';
    }

    public function make(string $source, string $target): void
    {
        $this->images
            ->decodePath($source)
            // coverDown: crop to the exact size, but never enlarge a small image.
            ->coverDown(config('attachments.thumbnail.width'), config('attachments.thumbnail.height'))
            ->save($target, quality: config('attachments.thumbnail.quality'));
    }
}
