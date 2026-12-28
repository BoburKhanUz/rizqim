<?php

namespace App\Domain\Courier\Sync;

use App\Domain\Courier\Enums\CourierSyncRejectReason;
use App\Domain\Courier\Enums\CourierSyncStatus;

/**
 * Phase 7, K1-S1: what one op of POST /courier/sync came to; stored in courier_ops as it is answered (never a `retry`).
 */
final class SyncOutcome
{
    /**
     * @param  array<string, mixed>|null  $data  wait_s, attempts_left or due
     */
    private function __construct(
        public readonly CourierSyncStatus $status,
        public readonly ?CourierSyncRejectReason $reason = null,
        public readonly ?array $data = null,
    ) {}

    public static function applied(): self
    {
        return new self(CourierSyncStatus::APPLIED);
    }

    public static function duplicate(): self
    {
        return new self(CourierSyncStatus::DUPLICATE);
    }

    /**
     * @param  array<string, mixed>|null  $data
     */
    public static function rejected(CourierSyncRejectReason $reason, ?array $data = null): self
    {
        return new self(CourierSyncStatus::REJECTED, $reason, $data);
    }
}
