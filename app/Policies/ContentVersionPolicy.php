<?php

namespace App\Policies;

use App\Enums\PermissionEnum;
use App\Enums\PublishableTypeEnum;
use App\Models\Admin;
use App\Models\ContentVersion;
use App\Models\Customer;

/**
 * Versions of pages and products share their routes, but not their permissions. That nobody approves
 * their own work is checked in ContentVersionService, because super admins skip policies.
 */
class ContentVersionPolicy
{
    public function view(Admin|Customer $user, ContentVersion $version): bool
    {
        return $user->can(PublishableTypeEnum::fromModel($version->contentable_type)->viewPermission()->value);
    }

    public function update(Admin|Customer $user, ContentVersion $version): bool
    {
        return $user->can(PublishableTypeEnum::fromModel($version->contentable_type)->managePermission()->value);
    }

    public function publish(Admin|Customer $user, ContentVersion $version): bool
    {
        return $user->can(PermissionEnum::CONTENT_PUBLISH->value) && $this->view($user, $version);
    }
}
