<?php

namespace App\Domain\Courier\Http\Requests;

use App\Domain\Courier\Cash\CashAccounts;
use App\Domain\Courier\Cash\CashPositions;
use App\Domain\Courier\Cash\RequestKey;
use App\Domain\Courier\Models\CourierCashAccount;
use App\Domain\Courier\Models\CourierCashHandover;
use App\Services\Idempotency\IdempotencyService;
use App\Support\Money;
use App\Support\RowId;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Phase 7, K1-S0: the base of the courier app's request bodies. Who may call is the route's (courier.access, or a
 * permission of /dispatch/*); a form request only says what a well-formed body is, so that a malformed one is a 422
 * before anything else runs, and so that the API description and the generated clients carry the fields. What needs
 * the store's rows (is the delivery this courier's, is the courier assignable) is the handler's.
 */
abstract class CourierRequest extends FormRequest
{
    /**
     * `version` of the /dispatch/deliveries/{uuid}/* writes: the delivery's version the staff's page showed. Sent and no
     * longer the current one: 409 `version_conflict` with the current `version` and `state`, nothing done (without it a
     * "reassign" pressed on an accepted delivery becomes a hand-over on the way when the courier has just picked it up).
     * Public: the API description reads the rule.
     */
    public const VERSION = 'nullable|integer|min:1';

    /**
     * K2: cash that changes hands, in so'm: above zero, two decimals at most; WholeSom beside it (whole so'm only). Public:
     * the API description reads the rule.
     */
    public const AMOUNT = 'numeric|decimal:0,2|gt:0|max:9999999999';

    public function authorize(): bool
    {
        return true;
    }

    /** The account at the caller's store of the courier the route names, to know a sum with tiyin that is there already. */
    protected function cashAccount(): ?CourierCashAccount
    {
        $courierId = RowId::parse($this->route('courier_id'));
        $storeId = $this->user()?->store_id;

        return $courierId !== null && $storeId !== null ? app(CashAccounts::class)->find((int) $storeId, $courierId) : null;
    }

    /**
     * The sums the courier may be asked for now, to the tiyin: their debt, what a pickup they wait for is refused without, and everything; and
     * what this very request (its key) has received already, so that it is answered again. Asked only when there are tiyin in the sum.
     *
     * @return list<string>
     */
    protected function dueNow(): array
    {
        $courierId = RowId::parse($this->route('courier_id'));
        $storeId = (int) $this->user()?->store_id;
        $sum = $this->input('counted_amount');
        if ($courierId === null || $storeId === 0 || !is_scalar($sum) || !str_contains((string) $sum, '.')) {
            return [];
        }
        $positions = app(CashPositions::class);
        $position = $positions->of($storeId, $courierId, $this->cashAccount());
        $goods = array_column($positions->awaited($storeId, $courierId), 'goods');
        $before = CourierCashHandover::query()->where('store_id', $storeId)->where('courier_id', $courierId)
            ->where('request_key', RequestKey::of((string) $this->header(IdempotencyService::HEADER)))->value('counted_amount');

        return array_values(array_filter([
            $position->balance->toString(),
            $position->maxReceivable(Money::sum(...$goods))->toString(),
            ...array_map(fn (Money $one) => $position->missingFor($one)->toString(), $goods),
            $before !== null ? (string) $before : null,
        ], fn (?string $sum) => $sum !== null));
    }

    /** The `version` of the body; null when it was left out (not checked). */
    public function seenVersion(): ?int
    {
        return $this->filled('version') ? $this->integer('version') : null;
    }
}
