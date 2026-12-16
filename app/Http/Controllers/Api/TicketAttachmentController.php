<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\StoreTicketAttachmentRequest;
use App\Http\Resources\AttachmentResource;
use App\Http\Responses\ApiResponse;
use App\Models\Attachment;
use App\Models\Ticket;
use App\Services\AttachmentUploader;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/** Files attached to the ticket itself (files on comments come with the comment). */
class TicketAttachmentController extends Controller
{
    public function index(Request $request, Ticket $ticket)
    {
        Gate::authorize('view', $ticket);

        return ApiResponse::success(
            data: AttachmentResource::collection($ticket->getMedia(Attachment::COLLECTION))->resolve($request),
            message: 'Attachments retrieved successfully.'
        );
    }

    public function store(StoreTicketAttachmentRequest $request, Ticket $ticket, AttachmentUploader $uploader)
    {
        // Authorization (comment policy) and validation happen in StoreTicketAttachmentRequest.
        $attachments = DB::transaction(
            fn () => $uploader->attachMany($ticket, $request->file('attachments'), $request->user())
        );

        return ApiResponse::success(
            data: AttachmentResource::collection($attachments)->resolve($request),
            message: 'Attachments uploaded successfully.',
            status: 201
        );
    }
}
