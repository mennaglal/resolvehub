<?php

namespace App\Http\Controllers\Api;

use App\Events\CommentAdded;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\StoreCommentRequest;
use App\Http\Resources\TicketCommentResource;
use App\Http\Responses\ApiResponse;
use App\Models\Ticket;
use App\Services\AttachmentUploader;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class TicketCommentController extends Controller
{
    /** The thread of a ticket, oldest first. Customers never get internal notes. */
    public function index(Request $request, Ticket $ticket)
    {
        Gate::authorize('view', $ticket);

        $comments = $ticket->comments()
            ->visibleTo($request->user())
            // Eager load everything the resource touches: author names and the
            // attachments (media). Without this, every comment would cost 2 queries.
            ->with(['author', 'media'])
            ->oldest()
            ->oldest('id')
            ->paginate(20);

        return ApiResponse::success(
            data: TicketCommentResource::collection($comments)->resolve($request),
            message: 'Comments retrieved successfully.',
            meta: [
                'current_page' => $comments->currentPage(),
                'last_page' => $comments->lastPage(),
                'per_page' => $comments->perPage(),
                'total' => $comments->total(),
            ]
        );
    }

    public function store(StoreCommentRequest $request, Ticket $ticket, AttachmentUploader $uploader)
    {
        // Authorization (comment policy) and validation both happen in StoreCommentRequest.
        $user = $request->user();

        $comment = DB::transaction(function () use ($request, $ticket, $uploader, $user) {
            $comment = $ticket->comments()->create([
                'user_id' => $user->id,
                'body' => $request->validated('body'),
                // Only staff can reach `true`; the request already rejected customers who tried.
                'is_internal' => $user->isStaff() && $request->boolean('is_internal'),
            ]);

            $uploader->attachMany($comment, $request->file('attachments', []), $user);

            return $comment;
        });

        // Dispatched here, AFTER the transaction committed, so no listener can ever
        // act on a comment that was rolled back (for example when a file was rejected).
        CommentAdded::dispatch($comment);

        $comment->load(['author', 'media']);

        return ApiResponse::success(
            data: (new TicketCommentResource($comment))->resolve($request),
            message: 'Comment added successfully.',
            status: 201
        );
    }
}
