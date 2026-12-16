<?php

namespace App\Attachments;

use Spatie\Image\Enums\Fit;
use Spatie\Image\Image;

class SpatieImageThumbnailer implements Thumbnailer
{
    public function name(): string
    {
        return 'spatie/image';
    }

    public function make(string $source, string $target): void
    {
        Image::load($source)
            ->fit(Fit::Crop, config('attachments.thumbnail.width'), config('attachments.thumbnail.height'))
            ->quality(config('attachments.thumbnail.quality'))
            ->save($target);
    }
}
