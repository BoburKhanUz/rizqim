<?php

namespace App\Domain\Courier\Http\Requests;

use App\Domain\Courier\Enums\CourierOpType;
use App\Domain\Courier\Enums\FailReason;
use Illuminate\Validation\Rule;

/**
 * POST /courier/sync (7.2): the batch of delivery actions a phone queued. A malformed batch is a 422 and none of its
 * ops is applied. No Idempotency-Key: every op carries its own `op_id`.
 *
 * `payload` by `type`: picked_up `{}`; arrived `{lat?, lng?, acc?, far?}`; delivered `{code?, cash_collected, lat?,
 * lng?, acc?}`; failed `{reason, note?, call_attempts?, lat?, lng?}`; returned `{}`. A confirmation code is checked
 * and forgotten: never stored, never logged. The body is at most 64 KB (nginx answers a larger one 413).
 */
class CourierSyncRequest extends CourierRequest
{
    /**
     * A time of the phone: ISO 8601 with a zone, whole seconds or 3 or 6 digits of them (Dart's toIso8601String). The
     * phone's clock may be wrong by any amount (the server shifts every time by `sent_at`), so the bounds refuse only
     * what no phone shows. Public: the API description reads the rule.
     */
    public const TIME = 'required|date_format:Y-m-d\TH:i:sp,Y-m-d\TH:i:s.vp,Y-m-d\TH:i:s.up|after_or_equal:1970-01-01|before:2100-01-01';

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            /** This installation: the device of the caller's token (403 `device_invalid`), and, while a shift is open, the shift's (403 `device_mismatch`). */
            'device_uuid' => 'required|uuid',
            /**
             * The phone's clock when the batch left: the server shifts every `occurred_at` by the difference.
             *
             * @format date-time
             */
            'sent_at' => self::TIME,
            /** In the order they happened; at most 50. */
            'ops' => 'required|array|min:1|max:' . (int) config('courier.sync.max_ops'),
            /** A UUIDv7 the app made when the courier pressed; the same one on every retry. */
            'ops.*.op_id' => 'required|uuid:7|distinct:ignore_case',
            /** The app's own counter of ops, growing: never the same twice. */
            'ops.*.seq' => 'required|integer|min:0|distinct',
            'ops.*.type' => ['required', Rule::enum(CourierOpType::class)],
            'ops.*.delivery_uuid' => 'required|uuid',
            /**
             * When the courier pressed, by the phone's clock.
             *
             * @format date-time
             */
            'ops.*.occurred_at' => self::TIME,
            /** true: the op was queued without a connection. */
            'ops.*.offline' => 'required|boolean',
            'ops.*.payload' => 'present|array',
            /** delivered, code mode: the customer's code. Missing: refused online (`confirmation_required`), applied and marked `disputed` when `offline`. */
            'ops.*.payload.code' => 'nullable|string|max:8',
            /** delivered: the courier took the cash (must be true for a cash order). */
            'ops.*.payload.cash_collected' => 'required_if:ops.*.type,delivered|boolean',
            /** failed. */
            'ops.*.payload.reason' => ['required_if:ops.*.type,failed', Rule::enum(FailReason::class)],
            'ops.*.payload.note' => 'nullable|string|max:255',
            /** failed: how many times the courier called the customer. */
            'ops.*.payload.call_attempts' => 'nullable|integer|min:0|max:50',
            /** A point is both: lat and lng, or neither. */
            'ops.*.payload.lat' => 'nullable|required_with:ops.*.payload.lng|numeric|between:-90,90',
            'ops.*.payload.lng' => 'nullable|required_with:ops.*.payload.lat|numeric|between:-180,180',
            /** Accuracy of the point, metres. */
            'ops.*.payload.acc' => 'nullable|numeric|min:0|max:100000',
            /** arrived: the courier confirmed "I am there" although the phone was far from the address. */
            'ops.*.payload.far' => 'nullable|boolean',
        ];
    }
}
