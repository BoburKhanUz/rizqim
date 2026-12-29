<?php

namespace App\Domain\Partner\Alerts;

use App\Domain\Partner\Models\OrderAlertDelivery;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Phase 8, H2-S3 (docs/PHASE8_PLAN.md 6.8): one receiver of an unanswered alarm's SMS: a person of the store, or one of
 * the numbers the branch wrote down (`extraPhoneNo`: its `n`), exactly one of the two, as order_alert_deliveries has it.
 * The number is for the gateway only: a job or a row names the receiver, never the number.
 *
 * Another number confirmed in the place of a removed one is another receiver, also of an alarm that rings already: a
 * row written before this number was confirmed (`since`) told the one before it. An alarm's rows are kept apart by
 * their key, so the row of the place's next number has the place plus PLACES: 1, 3, 5 are the numbers that were in
 * place 1, one after another.
 */
final readonly class SmsRecipient
{
    /** A branch's places for numbers (partner_alert_settings_phones_check) */
    private const PLACES = 2;

    /** order_alert_deliveries_ranges_check */
    private const MAX_NO = 9;

    public function __construct(
        public string $phone,
        public ?int $userId = null,
        public ?int $extraPhoneNo = null,
        public ?CarbonInterface $since = null,
    ) {}

    public function is(?int $userId, ?int $extraPhoneNo): bool
    {
        return $this->userId === $userId && $this->extraPhoneNo === $extraPhoneNo;
    }

    /**
     * Whether one of the alarm's SMS so far went to this receiver.
     *
     * @param  Collection<int, OrderAlertDelivery>  $rows  user_id, extra_phone_no, created_at
     */
    public function told(Collection $rows): bool
    {
        if ($this->extraPhoneNo === null) {
            return $rows->contains(fn (OrderAlertDelivery $row) => $this->is($row->user_id, $row->extra_phone_no));
        }

        return $this->rowNo($rows) > self::MAX_NO
            || $this->ofPlace($rows)->contains(fn (OrderAlertDelivery $row) => $this->since === null || $row->created_at === null || $row->created_at->greaterThanOrEqualTo($this->since));
    }

    /**
     * extra_phone_no of the row of the next SMS to this receiver.
     *
     * @param  Collection<int, OrderAlertDelivery>  $rows
     * @return int|null null: a person
     */
    public function rowNo(Collection $rows): ?int
    {
        return $this->extraPhoneNo !== null ? $this->extraPhoneNo + self::PLACES * $this->ofPlace($rows)->count() : null;
    }

    /**
     * @param  Collection<int, OrderAlertDelivery>  $rows
     * @return Collection<int, OrderAlertDelivery>
     */
    private function ofPlace(Collection $rows): Collection
    {
        return $rows->filter(fn (OrderAlertDelivery $row) => $row->extra_phone_no !== null && ($row->extra_phone_no - (int) $this->extraPhoneNo) % self::PLACES === 0);
    }
}
