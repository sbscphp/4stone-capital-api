<?php

namespace App\Services\External\Payment\Data;

final readonly class ResolvedAccountData
{
    public function __construct(
        public string $accountName,
        public string $accountNumber,
        public string $bankCode,
    ) {}

    /**
     * @return array{account_name: string, account_number: string, bank_code: string}
     */
    public function toArray(): array
    {
        return [
            'account_name' => $this->accountName,
            'account_number' => $this->accountNumber,
            'bank_code' => $this->bankCode,
        ];
    }
}
