<?php

namespace App\Http\Resources;

use App\Models\Attachment;
use App\Models\TicketComment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin TicketComment */
class TicketCommentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'body' => $this->body,
            'is_internal' => $this->is_internal,

            'author' => [
                'id' => $this->author?->id,
                'name' => $this->author?->name,
                'role' => $this->author?->role?->value,
            ],

            // Uses the already-loaded `media` relation (see the controller's with()).
            'attachments' => AttachmentResource::collection(
                $this->getMedia(Attachment::COLLECTION)
            )->resolve($request),

            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
