<?php

namespace App\Enums;

use App\Enums\Concerns\HasEnumHelpers;

/**
 * Every admin permission, named `{resource}.{action}`. This enum is the only place permission
 * strings are written; RolesAndPermissionsSeeder syncs it to the database.
 *
 * Customers have no permissions: their access is decided by ownership in policies.
 */
enum PermissionEnum: string
{
    use HasEnumHelpers;

    case ADMINS_VIEW = 'admins.view';
    case ADMINS_CREATE = 'admins.create';
    case ADMINS_UPDATE = 'admins.update';
    case ADMINS_DELETE = 'admins.delete';
    case ROLES_VIEW = 'roles.view';
    case ROLES_MANAGE = 'roles.manage';

    case CUSTOMERS_VIEW = 'customers.view';
    case CUSTOMERS_UPDATE = 'customers.update';
    case CUSTOMERS_SUSPEND = 'customers.suspend';

    case KYC_APPLICATIONS_VIEW = 'kyc_applications.view';
    case KYC_APPLICATIONS_REVIEW = 'kyc_applications.review';
    case KYC_APPLICATIONS_APPROVE = 'kyc_applications.approve';

    case TRANSACTIONS_VIEW = 'transactions.view';
    case WITHDRAWALS_VIEW = 'withdrawals.view';
    case WITHDRAWALS_APPROVE = 'withdrawals.approve';
    case RECONCILIATION_VIEW = 'reconciliation.view';
    case RECONCILIATION_MANAGE = 'reconciliation.manage';

    case PRODUCTS_VIEW = 'products.view';
    case PRODUCTS_MANAGE = 'products.manage';
    case PRODUCTS_LAUNCH = 'products.launch';
    case CONTENT_VIEW = 'content.view';
    case CONTENT_MANAGE = 'content.manage';
    case CONTENT_PUBLISH = 'content.publish';
    case SECTION_TYPES_MANAGE = 'section_types.manage';

    case WAITLIST_ENTRIES_VIEW = 'waitlist_entries.view';
    case WAITLIST_ENTRIES_MANAGE = 'waitlist_entries.manage';
    case CONTACT_MESSAGES_VIEW = 'contact_messages.view';
    case CONTACT_MESSAGES_MANAGE = 'contact_messages.manage';

    case REPORTS_VIEW = 'reports.view';
    case AUDIT_LOGS_VIEW = 'audit_logs.view';
    case SETTINGS_VIEW = 'settings.view';
    case SETTINGS_MANAGE = 'settings.manage';

    public function label(): string
    {
        return str($this->value)->replace(['.', '_'], ' ')->ucfirst()->toString();
    }

    /**
     * The part before the dot, which groups permissions in the role editor.
     */
    public function resource(): string
    {
        return str($this->value)->before('.')->toString();
    }

    /**
     * Read-only permissions, used for the auditor role.
     *
     * @return array<int, self>
     */
    public static function viewOnly(): array
    {
        return array_values(array_filter(
            self::cases(),
            fn (self $permission): bool => str_ends_with($permission->value, '.view'),
        ));
    }
}
