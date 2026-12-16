<?php

namespace App\Attachments;

/**
 * "Make a small preview of this image": the same job done by two different
 * libraries, so they can be compared side by side (see `attachments:compare`).
 *
 * The app itself uses Medialibrary's own `thumb` conversion (Spatie\Image under
 * the hood); these classes exist for the comparison and as a plain-library option.
 */
interface Thumbnailer
{
    public function name(): string;

    /** Read $source, write a cropped thumbnail to $target (format follows the extension). */
    public function make(string $source, string $target): void;
}
