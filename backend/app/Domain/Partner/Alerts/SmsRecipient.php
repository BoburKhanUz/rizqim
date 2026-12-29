<?php

namespace App\Domain\Partner\Alerts;

/**
 * Phase 8, H2-S3 (docs/PHASE8_PLAN.md 6.8): one receiver of an unanswered alarm's SMS: a person of the store, or one of
 * the numbers the branch wrote down (`extraPhoneNo`: its `n`), exactly one of the two, as order_alert_deliveries has it.
 * The number is for the gateway only: a job or a row names the receiver, never the number.
 */
final readonly class SmsRecipient
{
    public function __construct(
        public string $phone,
        public ?int $userId = null,
        public ?int $extraPhoneNo = null,
    ) {}

    public function is(?int $userId, ?int $extraPhoneNo): bool
    {
        return $this->userId === $userId && $this->extraPhoneNo === $extraPhoneNo;
    }
}
