<?php

namespace App\Services;

use App\Models\Ticket;
use App\Models\TicketAttachment;
use App\Models\TicketComment;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\Drivers\Gd\Driver as GdDriver;
use Intervention\Image\ImageManager as InterventionImageManager;
use Throwable;

class TicketAttachmentService
{
    public function store(UploadedFile $file, Ticket $ticket, User $user, ?TicketComment $comment = null): TicketAttachment
    {
        $disk = config('filesystems.ticket_attachments_disk', 'seaweedfs');
        $directory = "tickets/{$ticket->id}/attachments";
        $extension = strtolower($file->guessExtension() ?: $file->getClientOriginalExtension());
        $filename = Str::uuid().'.'.$extension;
        $path = $file->storeAs($directory, $filename, $disk);
        $thumbnailPath = null;

        if (str_starts_with((string) $file->getMimeType(), 'image/')) {
            try {
                $thumbnailPath = $directory.'/'.Str::uuid().'-thumb.jpg';
                $imageManager = new InterventionImageManager(new GdDriver());

                $thumbnail = $imageManager->read($file->getRealPath())
                    ->scaleDown(width: 400, height: 400)
                    ->toJpeg(quality: 75);
                Storage::disk($disk)->put($thumbnailPath, (string) $thumbnail);
            } catch (Throwable $exception) {
                Storage::disk($disk)->delete($path);
                throw $exception;
            }
        }

        return TicketAttachment::create([
            'ticket_id' => $ticket->id,
            'comment_id' => $comment?->id,
            'user_id' => $user->id,
            'disk' => $disk,
            'path' => $path,
            'thumbnail_path' => $thumbnailPath,
            'original_name' => $file->getClientOriginalName(),
            'mime_type' => $file->getMimeType() ?: 'application/octet-stream',
            'size' => $file->getSize(),
        ]);
    }

    public function temporaryUrl(TicketAttachment $attachment): string
    {
        return Storage::disk('seaweedfs_public')->temporaryUrl($attachment->path, now()->addMinutes(5));
    }

    public function thumbnailTemporaryUrl(TicketAttachment $attachment): ?string
    {
        return $attachment->thumbnail_path
            ? Storage::disk('seaweedfs_public')->temporaryUrl($attachment->thumbnail_path, now()->addMinutes(5))
            : null;
    }
}
