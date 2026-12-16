<?php

namespace App\Policies;

use App\Models\Attachment;
use App\Models\User;

class AttachmentPolicy
{
    /**
     * Whoever may read the ticket may open its attachments, except files that sit
     * on an internal note: those are for staff only, like the note itself.
     */
    public function view(User $user, Attachment $attachment): bool
    {
        $ticket = $attachment->ticket();

        if ($ticket === null) {
            return false;
        }

        if ($attachment->isInternal() && ! $user->isStaff()) {
            return false;
        }

        return $user->can('view', $ticket);
    }
}
