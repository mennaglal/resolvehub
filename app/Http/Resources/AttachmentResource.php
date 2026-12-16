<?php

namespace App\Http\Resources;

use App\Attachments\AttachmentUrlSigner;
use App\Models\Attachment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Attachment */
class AttachmentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $signer = app(AttachmentUrlSigner::class);

        return [
            'id' => $this->id,
            'name' => $this->originalName(),
            'mime_type' => $this->mime_type,
            'size' => $this->size,
            'is_image' => str_starts_with((string) $this->mime_type, 'image/'),

            // Short-lived links. When they expire, call GET /api/attachments/{id}
            // for fresh ones.
            'url' => $signer->download($this->resource),
            'thumbnail_url' => $signer->thumbnail($this->resource),
            'url_expires_in' => $signer->ttlMinutes() * 60,

            'uploaded_by' => $this->uploadedById(),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
