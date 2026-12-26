<?php

namespace App\Services\Setting;

use App\Enums\AuditEventEnum;
use App\Exceptions\ApiException;
use App\Models\Admin;
use App\Models\Customer;
use App\Services\AuditLog\AuditLogService;
use App\Services\BaseService;

/**
 * Settings and preferences an admin or customer manages for themselves.
 */
class SettingService extends BaseService
{
    public function __construct(private readonly AuditLogService $auditLogService) {}

    /**
     * Changes only the settings present in `$data`.
     *
     * @param  array{mfa?: array{enabled: bool|int|string}}  $data
     */
    public function update(Admin|Customer $account, array $data): Admin|Customer
    {
        return $this->transaction(function () use ($account, $data): Admin|Customer {
            if (isset($data['mfa'])) {
                $this->updateMfa($account, (bool) $data['mfa']['enabled']);
            }

            return $account;
        });
    }

    private function updateMfa(Admin|Customer $account, bool $isEnabled): void
    {
        if (! $isEnabled && $account->isMfaAlwaysOn()) {
            throw new ApiException('Multi-factor authentication is required and cannot be turned off.', 403);
        }

        if ($account->is_mfa_enabled === $isEnabled) {
            return;
        }

        $account->forceFill(['is_mfa_enabled' => $isEnabled])->save();
        $this->auditLogService->record($isEnabled ? AuditEventEnum::MFA_ENABLED : AuditEventEnum::MFA_DISABLED, $account, actor: $account);
    }
}
