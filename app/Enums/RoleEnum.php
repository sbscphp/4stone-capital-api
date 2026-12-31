<?php

namespace App\Enums;

use App\Enums\Concerns\HasEnumHelpers;

/**
 * Admin roles (guard `admin`). See docs/technical-spec.md §3.
 * SUPER_ADMIN is also granted everything through Gate::before in AppServiceProvider.
 */
enum RoleEnum: string
{
    use HasEnumHelpers;

    case SUPER_ADMIN = 'super_admin';
    case COMPLIANCE_OFFICER = 'compliance_officer';
    case RELATIONSHIP_MANAGER = 'relationship_manager';
    case OPERATIONS = 'operations';
    case CONTENT_EDITOR = 'content_editor';
    case AUDITOR = 'auditor';

    public function label(): string
    {
        return match ($this) {
            self::SUPER_ADMIN => 'Super admin',
            self::COMPLIANCE_OFFICER => 'Compliance officer',
            self::RELATIONSHIP_MANAGER => 'Relationship manager',
            self::OPERATIONS => 'Operations',
            self::CONTENT_EDITOR => 'Content editor',
            self::AUDITOR => 'Auditor',
        };
    }

    /**
     * The permissions this role is first seeded with. Admins may change them afterwards.
     *
     * @return array<int, PermissionEnum>
     */
    public function permissions(): array
    {
        return match ($this) {
            self::SUPER_ADMIN => PermissionEnum::cases(),
            self::COMPLIANCE_OFFICER => [
                PermissionEnum::CUSTOMERS_VIEW,
                PermissionEnum::CUSTOMERS_SUSPEND,
                PermissionEnum::KYC_APPLICATIONS_VIEW,
                PermissionEnum::KYC_APPLICATIONS_REVIEW,
                PermissionEnum::KYC_APPLICATIONS_APPROVE,
                PermissionEnum::PRODUCTS_VIEW,
                PermissionEnum::PRODUCTS_LAUNCH,
                PermissionEnum::TRANSACTIONS_VIEW,
                PermissionEnum::WITHDRAWALS_VIEW,
                PermissionEnum::REPORTS_VIEW,
                PermissionEnum::AUDIT_LOGS_VIEW,
            ],
            self::RELATIONSHIP_MANAGER => [
                PermissionEnum::CUSTOMERS_VIEW,
                PermissionEnum::KYC_APPLICATIONS_VIEW,
                PermissionEnum::KYC_APPLICATIONS_REVIEW,
                PermissionEnum::TRANSACTIONS_VIEW,
                PermissionEnum::WITHDRAWALS_VIEW,
                PermissionEnum::WAITLIST_ENTRIES_VIEW,
                PermissionEnum::WAITLIST_ENTRIES_MANAGE,
                PermissionEnum::CONTACT_MESSAGES_VIEW,
                PermissionEnum::CONTACT_MESSAGES_MANAGE,
            ],
            self::OPERATIONS => [
                PermissionEnum::CUSTOMERS_VIEW,
                PermissionEnum::TRANSACTIONS_VIEW,
                PermissionEnum::WITHDRAWALS_VIEW,
                PermissionEnum::WITHDRAWALS_APPROVE,
                PermissionEnum::RECONCILIATION_VIEW,
                PermissionEnum::RECONCILIATION_MANAGE,
                PermissionEnum::REPORTS_VIEW,
            ],
            self::CONTENT_EDITOR => [
                PermissionEnum::PRODUCTS_VIEW,
                PermissionEnum::PRODUCTS_MANAGE,
                PermissionEnum::CONTENT_VIEW,
                PermissionEnum::CONTENT_MANAGE,
                PermissionEnum::CONTENT_PUBLISH,
            ],
            self::AUDITOR => PermissionEnum::viewOnly(),
        };
    }
}
