<?php

namespace App\Domain\Partner\Http\Requests;

use Illuminate\Support\Carbon;
use Illuminate\Validation\Validator;

/**
 * PUT /me/order-alert-away: "not at work" for so many minutes (the server's clock counts) or until a moment, or back at
 * work. One of the two fields, never both.
 */
class OrderAlertAwayRequest extends PartnerRequest
{
    /** The phone counts "seven days from now" by its own clock */
    public const CLOCK_SLACK_MINUTES = 5;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $latest = now()->addDays((int) config('partner.alerts.away.max_days'))->addMinutes(self::CLOCK_SLACK_MINUTES);

        return [
            /** From now, by the server's clock: right on a phone whose clock is wrong. At most 7 days. Not together with `until`. */
            'minutes' => ['integer', 'min:1', 'max:' . (int) config('partner.alerts.away.max_days') * 24 * 60],
            /** ISO 8601 with a zone, in the future, at most 7 days ahead; null: back at work. One of `until` and `minutes` is required. */
            'until' => ['nullable', 'string', 'regex:' . self::TIME_PATTERN, 'date', 'after:now', 'before_or_equal:' . $latest->toIso8601String()],
        ];
    }

    /**
     * Exactly one of the two: `until` null is a value ("back at work"), so an absent field is not the same as a null one.
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator) {
            $sent = array_intersect_key((array) $this->all(), ['minutes' => true, 'until' => true]);
            if (count($sent) !== 1) {
                $validator->errors()->add('until', $sent === [] ? 'Muddat yozilmagan.' : 'Muddat ikki xil yozilgan.');
            }
        }];
    }

    /** The moment the caller is away until; null: back at work. */
    public function until(): ?Carbon
    {
        $minutes = $this->validated('minutes');
        if ($minutes !== null) {
            return now()->addMinutes((int) $minutes)->startOfSecond();
        }
        $until = $this->validated('until');

        return $until !== null ? Carbon::parse((string) $until)->utc()->startOfSecond() : null;
    }
}
