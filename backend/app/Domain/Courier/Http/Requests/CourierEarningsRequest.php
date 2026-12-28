<?php

namespace App\Domain\Courier\Http\Requests;

use App\Support\StoreTimezone;
use Illuminate\Validation\Validator;

/**
 * The query of GET /courier/earnings (K2): the same days as the history of deliveries (CourierDeliveriesRequest::days()).
 */
class CourierEarningsRequest extends CourierRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            /** The first day (YYYY-MM-DD, the store's time zone). Left out: 30 days up to `to`. */
            'from' => 'nullable|date_format:Y-m-d',
            /** The last day, included; at most 90 days after `from`. Left out: today. */
            'to' => 'nullable|date_format:Y-m-d|after_or_equal:from',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            [$from, $to] = CourierDeliveriesRequest::days($this->input('from'), $this->input('to'), StoreTimezone::of($this->user()?->store));
            if ($from->gt($to)) {
                $validator->errors()->add('from', "Boshlanish kuni oxirgi kundan keyin bo'lishi mumkin emas.");
            } elseif ($from->diffInDays($to) > CourierDeliveriesRequest::MAX_DAYS) {
                $validator->errors()->add('from', "Daromad bir so'rovda ko'pi bilan " . CourierDeliveriesRequest::MAX_DAYS . " kun uchun o'qiladi.");
            }
        });
    }
}
