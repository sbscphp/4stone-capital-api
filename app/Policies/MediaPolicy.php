<?php

namespace App\Policies;

use App\Enums\MediaPurposeEnum;
use App\Enums\PermissionEnum;
use App\Models\Admin;
use App\Models\Customer;
use App\Models\Media;
use Illuminate\Auth\Access\Response;

/**
 * Website files go by permission; personal files belong to whoever uploaded them. A refusal looks
 * like a missing file, so ids of other people's documents cannot be probed. Super admins skip this
 * policy, so MediaService also refuses changes to someone else's personal files.
 */
class MediaPolicy
{
    public function view(Admin|Customer $user, Media $media): Response
    {
        return $this->allowIf(match ($media->purpose) {
            MediaPurposeEnum::CONTENT => $user->can(PermissionEnum::CONTENT_VIEW->value),
            MediaPurposeEnum::ONBOARDING_DOCUMENT => $media->isUploadedBy($user) || $user->can(PermissionEnum::KYC_APPLICATIONS_VIEW->value),
            MediaPurposeEnum::AVATAR => $media->isUploadedBy($user),
        });
    }

    public function update(Admin|Customer $user, Media $media): Response
    {
        return $this->allowIf($media->purpose === MediaPurposeEnum::CONTENT
            ? $user->can(PermissionEnum::CONTENT_MANAGE->value)
            : $media->isUploadedBy($user));
    }

    public function delete(Admin|Customer $user, Media $media): Response
    {
        return $this->update($user, $media);
    }

    private function allowIf(bool $isAllowed): Response
    {
        return $isAllowed ? Response::allow() : Response::denyAsNotFound('The requested resource was not found.');
    }
}
