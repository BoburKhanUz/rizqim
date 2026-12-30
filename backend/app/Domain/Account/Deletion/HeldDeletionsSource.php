<?php

namespace App\Domain\Account\Deletion;

use App\Domain\Courier\Staff\OpenCash;
use App\Enums\AdminPermission;
use App\Services\Admin\Attention\AttentionItem;
use App\Services\Admin\Today\Attention\TodayAttentionSource;

/**
 * Phase 9, C0-S3 (second review, owner decision): "Bugun → Diqqat talab qiladi" — account deletions held back for
 * more than account_deletion.postpone_days past the day they were due. Only money owed to the person holds an
 * erasure that long: a customer's (AccountDeletion::moneyHold: a refund not given back, not decided, or a paid order nobody finished), or, since K2, a
 * former courier's (a store owes them: AccountDeletion::HELD_COURIER_CREDIT); every other reason ends at that limit. The
 * person asked to be forgotten and is still owed: somebody has to pay. The row opens that order, or the page of that
 * store; it names the request, the order or the store and the sum, nothing of the person.
 *
 * Registered by AccountDeletionServiceProvider (tagged AttentionSource::TAG): present once deletion is wired.
 * One small query on account_deletion_requests (state, execute_after index; pending rows are few), then one indexed
 * order lookup per listed row, and for a row without such an order the courier's cash.
 */
class HeldDeletionsSource extends TodayAttentionSource
{
    public function permission(): AdminPermission
    {
        return AdminPermission::ORDERS_VIEW;
    }

    public function kind(): string
    {
        return 'account_deletion_held';
    }

    public function label(): string
    {
        return "Hisobni o'chirish to'xtab turibdi: pul masalasi hal bo'lmagan";
    }

    public function severity(): string
    {
        return 'warning';
    }

    public function collect(int $limit): array
    {
        $now = now();
        $query = AccountDeletionRequest::query()->where('state', AccountDeletionRequest::PENDING)
            ->whereNotNull('postponed_from')->whereNull('final_notice_at')
            ->where('postponed_from', '<=', $now->copy()->subDays(max(0, (int) config('account_deletion.postpone_days', 30))));

        $items = [];
        foreach ((clone $query)->orderBy('postponed_from')->orderBy('id')->limit($limit)->get() as $request) {
            $hold = AccountDeletion::moneyHold((int) $request->user_id);
            $order = $hold['order'] ?? null;
            // The largest one first: the store to call
            $credit = $order === null ? collect(AccountDeletion::courierCash((int) $request->user_id)['credit'])->sortBy(fn (array $cash) => OpenCash::net($cash)->toFloat())->first() : null;
            $days = (int) $request->postponed_from->diffInDays($now);
            $items[] = new AttentionItem(
                kind: $this->kind(),
                severity: $this->severity(),
                title: $this->join(["O'chirish so'rovi №{$request->id}", $order !== null ? '#' . ($order->short_code ?? substr($order->uuid, 0, 8)) : null]) ?? '',
                subtitle: match (true) {
                    $hold !== null => match ($hold['why']) {
                        AccountDeletion::MONEY_UNDECIDED => "Pul qaytarish so'rovi hal qilinmagan",
                        AccountDeletion::MONEY_UNFINISHED => "To'langan buyurtma yakunlanmagan",
                        default => 'Buyurtma puli mijozga qaytarilmagan',
                    } . " · o'chirish {$days} kun kechikdi",
                    $credit !== null => "Restoran sobiq kuryerga " . $this->money(OpenCash::net($credit)->abs()) . " qarz, to'lanmagan · o'chirish {$days} kun kechikdi",
                    default => "O'chirish {$days} kun kechikdi, sababi topilmadi: keyingi tungi ishda hal bo'ladi",
                },
                href: match (true) {
                    $order !== null => '/orders/' . $order->uuid,
                    $credit !== null => '/stores/' . $credit['store_id'],
                    default => '/customers?deletion_request=' . $request->id,
                },
                since: $this->iso($request->postponed_from),
                storeId: $order !== null ? (int) $order->store_id : ($credit['store_id'] ?? null),
            );
        }

        return ['count' => $query->count(), 'items' => $items];
    }
}
