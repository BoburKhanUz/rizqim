<?php

namespace App\Domain\Fiscal;

/**
 * The provider's word about one receipt, and after how many attempts it was given: a send that came later makes it
 * worthless (FiscalService checks that under the row's lock). Made by FiscalService::askProvider only.
 */
final readonly class ProviderWord
{
    public function __construct(
        public string $receiptUuid,
        public ProviderAnswer $answer,
        public int $attempts,
    ) {}
}
