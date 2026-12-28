<?php

namespace App\Domain\Courier\Http\Requests;

use App\Domain\Courier\Enums\DeliveryScope;
use App\Support\StoreTimezone;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Validator;
use Illuminate\Validation\Rule;

/**
 * The query of GET /courier/deliveries (7.2).
 */
class CourierDeliveriesRequest extends CourierRequest
{
    /** The history without `from`: this many days, the last one included */
    public const DEFAULT_DAYS = 30;

    /** `to` is at most this many days after `from` */
    public const MAX_DAYS = 90;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            /** active (default) or history. */
            'scope' => ['nullable', Rule::enum(DeliveryScope::class)],
            /** History only: the first day (YYYY-MM-DD, the store's time zone). Left out: 30 days up to `to`. */
            'from' => 'nullable|date_format:Y-m-d',
            /** History only: the last day, included; at most 90 days after `from`. Left out: today. */
            'to' => 'nullable|date_format:Y-m-d|after_or_equal:from',
            /** History only: next_cursor of the previous page. */
            'cursor' => 'nullable|string|max:255',
        ];
    }

    /**
     * The days the history is read for (days()), checked after the fields themselves: not empty, not over MAX_DAYS.
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if ($validator->errors()->isNotEmpty() || $this->input('scope') !== DeliveryScope::HISTORY->value) {
                return;
            }
            [$from, $to] = self::days($this->input('from'), $this->input('to'), StoreTimezone::of($this->user()?->store));
            if ($from->gt($to)) {
                $validator->errors()->add('from', "Boshlanish kuni oxirgi kundan keyin bo'lishi mumkin emas.");
            } elseif ($from->diffInDays($to) > self::MAX_DAYS) {
                $validator->errors()->add('from', "Tarix bir so'rovda ko'pi bilan " . self::MAX_DAYS . " kun uchun o'qiladi.");
            }
        });
    }

    /**
     * The first and the last day of the history (both included), as midnights in $timezone (the store's): `to` left out
     * is today there, `from` left out makes DEFAULT_DAYS days.
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    public static function days(?string $from, ?string $to, string $timezone): array
    {
        $last = $to !== null ? Carbon::parse($to, $timezone)->startOfDay() : Carbon::now($timezone)->startOfDay();
        $first = $from !== null ? Carbon::parse($from, $timezone)->startOfDay() : $last->copy()->subDays(self::DEFAULT_DAYS - 1);

        return [$first, $last];
    }
}
