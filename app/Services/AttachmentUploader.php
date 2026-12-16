<?php

namespace App\Services;

use App\Models\Attachment;
use App\Models\TicketComment;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Spatie\Image\Exceptions\CouldNotLoadImage;
use Spatie\MediaLibrary\HasMedia;

class AttachmentUploader
{
    /**
     * Store one uploaded file on the private attachments disk.
     *
     * The file is saved under a random name, never the name the user chose:
     * that name is kept (as metadata) only to label the download. The extension
     * comes from the file's content, not from what the client claimed.
     *
     * @throws ValidationException when an image cannot be decoded to make its thumbnail
     */
    public function attach(HasMedia $owner, UploadedFile $file, User $uploader): Attachment
    {
        $originalName = $file->getClientOriginalName();
        $extension = $file->guessExtension() ?: $file->getClientOriginalExtension();
        $token = (string) Str::uuid();

        try {
            return $owner
                ->addMedia($file)
                ->usingName(pathinfo($originalName, PATHINFO_FILENAME))
                ->usingFileName(Str::uuid().'.'.$extension)
                ->withCustomProperties([
                    'original_name' => $originalName,
                    'uploaded_by' => $uploader->id,
                    'ticket_id' => $owner instanceof TicketComment ? $owner->ticket_id : $owner->getKey(),
                    'upload_token' => $token,
                ])
                ->toMediaCollection(Attachment::COLLECTION);
        } catch (CouldNotLoadImage $e) {
            // Medialibrary had already copied the original to the bucket when the
            // thumbnail step failed. Delete it (the model removes its files too),
            // otherwise it would sit in storage with no way to reach it.
            Attachment::query()
                ->where('model_type', $owner->getMorphClass())
                ->where('model_id', $owner->getKey())
                ->where('custom_properties->upload_token', $token)
                ->get()
                ->each->delete();

            throw ValidationException::withMessages([
                'attachments' => "The file \"{$originalName}\" is not a valid image.",
            ]);
        }
    }

    /**
     * @param  iterable<UploadedFile>  $files
     * @return list<Attachment>
     */
    public function attachMany(HasMedia $owner, iterable $files, User $uploader): array
    {
        $attachments = [];

        foreach ($files as $file) {
            $attachments[] = $this->attach($owner, $file, $uploader);
        }

        return $attachments;
    }
}
