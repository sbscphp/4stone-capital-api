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
    case PAYMENT_INITIALIZED = 'payment.initialized';
    case PAYMENT_INITIALIZATION_FAILED = 'payment.initialization_failed';
    case PAYMENT_VERIFIED = 'payment.verified';
    case PAYMENT_COMPLETED = 'payment.completed';
    case PAYMENT_FAILED = 'payment.failed';
    case PAYMENT_AMOUNT_MISMATCH = 'payment.amount_mismatch';
    case PAYMENT_WEBHOOK_RECEIVED = 'payment.webhook_received';
    case PAYMENT_WEBHOOK_REJECTED = 'payment.webhook_rejected';

    public function label(): string
    {
        return str($this->value)->replace(['.', '_'], ' ')->ucfirst()->toString();
    }
}
