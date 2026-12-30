<?php

namespace App\Domain\Account\Deletion;

use App\Domain\Courier\Staff\OpenCash;
use App\Domain\Courier\Staff\OwnerCashNotice;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Phase 7, K2-S7 (docs/PHASE7_K2_PLAN.md section 5, question 2): a former courier of the store asked for their account to be
 * deleted while the store and they still owe each other. Made at night (AccountEraser), sent to the store's owner in the
 * morning (DeletionNotices::untilDaytime), once per request and store for a debt and once for a credit. Like SendDeletionNotice it carries no name and no sum:
 * both are read when it runs, and a request taken back or an account settled in the night is not announced.
 */
class SendCourierCashNotice implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    /** Seconds between tries */
    public int $backoff = 300;

    public function __construct(
        public readonly int $requestId,
        public readonly int $storeId,
    ) {}

    public function handle(OpenCash $open, OwnerCashNotice $notice): void
    {
        $request = AccountDeletionRequest::query()->whereKey($this->requestId)->first();
        if ($request === null || !$request->isPending()) {
            return;
        }
        $cash = collect($open->ofCourier((int) $request->user_id))->firstWhere('store_id', $this->storeId);
        if ($cash === null) {
            return;
        }

        $name = (string) User::query()->whereKey($request->user_id)->value('name');
        $notice->deliver($this->storeId, 'Sobiq kuryer hisobi', self::text($request, $name, $cash));
    }

    /**
     * @param  array{store_id: int, balance: string, held: string}  $cash
     */
    private static function text(AccountDeletionRequest $request, string $name, array $cash): string
    {
        $asked = "Sobiq kuryeringiz {$name} RIZQIM hisobini o'chirishni so'radi. Hisob-kitob yopilmagan: " . OpenCash::words($cash) . '.';
        if (OpenCash::isCredit($cash)) {
            return "{$asked}\n\nPul kuryerga to'lanmaguncha hisob o'chirilmaydi. Pulni bering va buni kuryerlar hisobida belgilang.";
        }
        // Null: told of a credit that became a debt in these hours; the night's job starts its time and tells of it
        $day = AccountDeletion::lastDayOfDebt($request, [$cash])?->timezone('Asia/Tashkent')->format('d.m.Y');
        $until = $day !== null ? "Hisob {$day} dan keyin o'chirilishi mumkin. Shu kungacha hisobni yoping." : 'Hisobni tezroq yoping.';

        return "{$asked}\n\n{$until} Keyin ham summa va ism restoran yozuvlarida qoladi.";
    }
}
