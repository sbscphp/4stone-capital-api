<?php

namespace App\Services\External\Payment\Data;

final readonly class BankData
{
    public function __construct(
        public string $name,
        public string $code,
    ) {}

    /**
     * @return array{name: string, code: string}
     */
    public function toArray(): array
    {
        return ['name' => $this->name, 'code' => $this->code];
    }
}
