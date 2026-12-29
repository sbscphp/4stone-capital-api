<?php

namespace App\Services\Media;

use App\Enums\MediaPurposeEnum;
use App\Models\Admin;
use App\Models\Customer;
use App\Models\Media;
use App\Services\BaseService;
use Illuminate\Http\UploadedFile;

/**
 * The profile photo an admin or customer manages for themselves. Audited as media events.
 */
class AvatarService extends BaseService
{
    public function __construct(private readonly MediaService $mediaService) {}

    public function replace(Admin|Customer $account, UploadedFile $file): Media
    {
        $avatar = $this->mediaService->upload($account, $file, MediaPurposeEnum::AVATAR);
        $this->swap($account, $avatar);

        return $avatar;
    }

    public function remove(Admin|Customer $account): void
    {
        $this->swap($account, null);
    }

    /**
     * The row is locked, so of two uploads at once each deletes the photo it really replaced.
     */
    private function swap(Admin|Customer $account, ?Media $avatar): void
    {
        $previous = $this->transaction(function () use ($account, $avatar): ?Media {
            $locked = $account->newQuery()->lockForUpdate()->findOrFail($account->getKey());
            $previous = $locked->avatar()->first();
            $locked->forceFill(['avatar_id' => $avatar?->getKey()])->save();

            return $previous;
        });

        if ($previous !== null) {
            $this->mediaService->delete($account, $previous);
        }
    }
}
