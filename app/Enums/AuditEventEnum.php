<?php

namespace App\Enums;

use App\Enums\Concerns\HasEnumHelpers;

/**
 * Every event written to the audit log. Add a case for each new audited action.
 */
enum AuditEventEnum: string
{
    use HasEnumHelpers;

    case LOGIN_SUCCEEDED = 'auth.login_succeeded';
    case LOGIN_FAILED = 'auth.login_failed';
    case LOGIN_LOCKED = 'auth.login_locked';
    case LOGGED_OUT = 'auth.logged_out';
    case OTP_SENT = 'auth.otp_sent';
    case OTP_FAILED = 'auth.otp_failed';
    case MFA_ENABLED = 'auth.mfa_enabled';
    case MFA_DISABLED = 'auth.mfa_disabled';
    case PASSWORD_RESET_REQUESTED = 'auth.password_reset_requested';
    case PASSWORD_RESET = 'auth.password_reset';
    case PASSWORD_CHANGED = 'auth.password_changed';
    case ADMIN_INVITED = 'admin.invited';
    case ADMIN_INVITATION_RESENT = 'admin.invitation_resent';
    case ADMIN_INVITATION_ACCEPTED = 'admin.invitation_accepted';
    case ADMIN_UPDATED = 'admin.updated';
    case ADMIN_ACTIVATED = 'admin.activated';
    case ADMIN_DEACTIVATED = 'admin.deactivated';
    case PROFILE_UPDATED = 'profile.updated';
    case CUSTOMER_DELETED = 'customer.deleted';
    case ROLE_CREATED = 'role.created';
    case ROLE_UPDATED = 'role.updated';
    case ROLE_DELETED = 'role.deleted';
    case SYSTEM_SETTING_UPDATED = 'system_setting.updated';
    case MEDIA_UPLOADED = 'media.uploaded';
    case MEDIA_UPDATED = 'media.updated';
    case MEDIA_DELETED = 'media.deleted';
    case MEDIA_ACCESSED = 'media.accessed';
    case SECTION_TYPE_CREATED = 'section_type.created';
    case SECTION_TYPE_UPDATED = 'section_type.updated';
    case SECTION_TYPE_DELETED = 'section_type.deleted';
    case PAGE_CREATED = 'page.created';
    case PAGE_UPDATED = 'page.updated';
    case PAGE_DELETED = 'page.deleted';
    case SITE_BLOCK_CREATED = 'site_block.created';
    case SITE_BLOCK_UPDATED = 'site_block.updated';
    case SITE_BLOCK_DELETED = 'site_block.deleted';
    case ARTICLE_CREATED = 'article.created';
    case ARTICLE_UPDATED = 'article.updated';
    case ARTICLE_DELETED = 'article.deleted';
    case ARTICLE_CATEGORY_CREATED = 'article_category.created';
    case ARTICLE_CATEGORY_UPDATED = 'article_category.updated';
    case ARTICLE_CATEGORY_DELETED = 'article_category.deleted';
    case PRODUCT_CREATED = 'product.created';
    case PRODUCT_UPDATED = 'product.updated';
    case PRODUCT_DELETED = 'product.deleted';
    case PRODUCT_APPROVED = 'product.approved';
    case PRODUCT_OPENED = 'product.opened';
    case PRODUCT_CLOSED = 'product.closed';
    case CONTENT_DRAFT_SAVED = 'content.draft_saved';
    case CONTENT_DRAFT_DISCARDED = 'content.draft_discarded';
    case CONTENT_SUBMITTED = 'content.submitted';
    case CONTENT_WITHDRAWN = 'content.withdrawn';
    case CONTENT_CHANGES_REQUESTED = 'content.changes_requested';
    case CONTENT_SCHEDULED = 'content.scheduled';
    case CONTENT_PUBLISHED = 'content.published';
    case CONTENT_UNPUBLISHED = 'content.unpublished';
    case CONTENT_RESTORED = 'content.restored';
    case WAITLIST_EXPORTED = 'waitlist.exported';
    case WAITLIST_ENTRY_DELETED = 'waitlist.entry_deleted';
    case CONTACT_MESSAGE_UPDATED = 'contact_message.updated';
    case CONTACT_MESSAGE_DELETED = 'contact_message.deleted';
    case CONTACT_MESSAGES_EXPORTED = 'contact_message.exported';
    case PAYMENT_INITIALIZED = 'payment.initialized';
    case PAYMENT_INITIALIZATION_FAILED = 'payment.initialization_failed';
    case PAYMENT_VERIFIED = 'payment.verified';
    case PAYMENT_COMPLETED = 'payment.completed';
    case PAYMENT_FAILED = 'payment.failed';
    case PAYMENT_AMOUNT_MISMATCH = 'payment.amount_mismatch';
    case PAYMENT_WEBHOOK_RECEIVED = 'payment.webhook_received';
    case PAYMENT_WEBHOOK_REJECTED = 'payment.webhook_rejected';

    /**
     * Sign-ins, codes, MFA and password changes: about the person, never about one client account.
     *
     * @return array<int, self>
     */
    public static function signInActivity(): array
    {
        return array_values(array_filter(self::cases(), fn (self $event): bool => str_starts_with($event->value, 'auth.')));
    }

    public function label(): string
    {
        return str($this->value)->replace(['.', '_'], ' ')->ucfirst()->toString();
    }
}
