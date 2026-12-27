<?php

namespace App\Domain\Courier\Contracts;

use App\Domain\Courier\Enums\CourierSyncRejectReason;

/**
 * Phase 7 (Z4, Z5): what DeliveryConfirmation::verify() found. `reason` is null when the hand-over may go on, else
 * one of CONFIRMATION_REQUIRED (no code given), CODE_INVALID (`attemptsLeft` tries remain) or CODE_LOCKED. The same
 * names are the `reason` of a rejected sync op and of the 422 of POST /orders/{uuid}/complete.
 */
final class CodeCheck
{
    private function __construct(
        public readonly ?CourierSyncRejectReason $reason,
        public readonly ?int $attemptsLeft = null,
    ) {}

    public static function passed(): self
    {
        return new self(null);
    }

    public static function required(): self
    {
        return new self(CourierSyncRejectReason::CONFIRMATION_REQUIRED);
    }

    public static function invalid(int $attemptsLeft): self
    {
        return new self(CourierSyncRejectReason::CODE_INVALID, max(0, $attemptsLeft));
    }

    public static function locked(): self
    {
        return new self(CourierSyncRejectReason::CODE_LOCKED, 0);
    }

    public function ok(): bool
    {
        return $this->reason === null;
    }
}
