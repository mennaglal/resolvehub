<?php

namespace App\Services;

use App\Models\TicketComment;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class SpatieTicketAttachmentService
{
    public function store(UploadedFile $file, TicketComment $comment): Media
    {
        $extension = strtolower($file->guessExtension() ?: $file->getClientOriginalExtension());

        return $comment
            ->addMedia($file)
            ->usingFileName(Str::uuid().'.'.$extension)
            ->toMediaCollection('attachments', config('filesystems.ticket_attachments_disk', 'seaweedfs'));
    }

    public function temporaryUrl(Media $media, ?string $conversion = null): string
    {
        $path = $media->getPathRelativeToRoot($conversion ?? '');

        return Storage::disk('seaweedfs_public')->temporaryUrl($path, now()->addMinutes(5));
    }
}
