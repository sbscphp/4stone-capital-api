<?php

namespace App\Policies;

use App\Enums\PermissionEnum;
use App\Models\Admin;
use App\Models\AuditLog;
use App\Models\Customer;

class AuditLogPolicy
{
    /**
     * Customers may always list; AuditLog::visibleTo() decides which entries they get.
     */
    public function viewAny(Admin|Customer $user): bool
    {
        return $user instanceof Customer || $user->can(PermissionEnum::AUDIT_LOGS_VIEW->value);
    }

    /**
     * Staff only: the detail route is not mounted for customers.
     */
    public function view(Admin|Customer $user, AuditLog $auditLog): bool
    {
        return $user->can(PermissionEnum::AUDIT_LOGS_VIEW->value);
    }
}
