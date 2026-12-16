<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\AttachmentResource;
use App\Http\Responses\ApiResponse;
use App\Models\Attachment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class AttachmentController extends Controller
{
    /**
     * One attachment with fresh temporary links.
     *
     * This is the "open this file" endpoint: the check happens here, on every
     * request, and only then is a link signed. The link itself carries no login.
     */
    public function show(Request $request, Attachment $attachment)
    {
        Gate::authorize('view', $attachment);

        return ApiResponse::success(
            data: (new AttachmentResource($attachment))->resolve($request),
            message: 'Attachment retrieved successfully.'
        );
    }
}
