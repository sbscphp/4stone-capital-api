<?php

namespace App\Policies;

use App\Enums\PermissionEnum;
use App\Models\Admin;
use App\Models\Customer;
use App\Models\Media;
use Illuminate\Auth\Access\Response;

/**
 * Anyone signed in may upload, and manages their own files. Beyond that:
 *
 * - the library (public files of staff) is open to all staff, and changed by those with content.manage;
 * - private files of customers open to staff who may view KYC applications;
 * - private files of staff are for their uploader only.
 *
 * A file someone may not see looks like a missing one, so ids cannot be probed. Super admins skip
 * this policy, so MediaService also refuses changes to someone else's personal files.
 */
class MediaPolicy
{
    public function view(Admin|Customer $user, Media $media): Response
    {
        return $this->canView($user, $media) ? Response::allow() : $this->notFound();
    }

    public function update(Admin|Customer $user, Media $media): Response
    {
        if ($media->isUploadedBy($user) || ($media->isInLibrary() && $user->can(PermissionEnum::CONTENT_MANAGE->value))) {
            return Response::allow();
        }

        return $this->canView($user, $media) ? Response::deny('You cannot change a file someone else uploaded.') : $this->notFound();
    }

    public function delete(Admin|Customer $user, Media $media): Response
    {
        return $this->update($user, $media);
    }

    private function canView(Admin|Customer $user, Media $media): bool
    {
        return $media->isUploadedBy($user)
            || ($user instanceof Admin && $media->isInLibrary())
            || ($media->isFromCustomer() && $user->can(PermissionEnum::KYC_APPLICATIONS_VIEW->value));
    }

    private function notFound(): Response
    {
        return Response::denyAsNotFound('The requested resource was not found.');
    }
}
