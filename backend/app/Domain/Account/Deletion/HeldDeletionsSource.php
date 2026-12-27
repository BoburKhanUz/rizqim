<?php

namespace App\Domain\Account\Deletion;

use App\Enums\AdminPermission;
use App\Services\Admin\Attention\AttentionItem;
use App\Services\Admin\Today\Attention\TodayAttentionSource;

/**
 * Phase 9, C0-S3 (second review, owner decision): "Bugun → Diqqat talab qiladi" — account deletions held back for
 * more than account_deletion.postpone_days past the day they were due. Only money owed to the customer holds an
 * erasure that long (a cancelled order still paid, a refund waiting for the store's manager): every other reason
 * ends at that limit. The person asked to be forgotten and the platform still owes them: somebody has to pay the
 * order back. The row opens that order; it names the request and the order, nothing of the person.
 *
 * Registered by AccountDeletionServiceProvider (tagged AttentionSource::TAG): present once deletion is wired.
 * One small query on account_deletion_requests (state, execute_after index; pending rows are few), then one indexed
 * order lookup per listed row.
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
        return "Hisobni o'chirish to'xtab turibdi: mijozga pul qaytarilmagan";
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
            $order = AccountDeletion::owedOrder((int) $request->user_id);
            $days = (int) $request->postponed_from->diffInDays($now);
            $items[] = new AttentionItem(
                kind: $this->kind(),
                severity: $this->severity(),
                title: $this->join(["O'chirish so'rovi №{$request->id}", $order !== null ? '#' . ($order->short_code ?? substr($order->uuid, 0, 8)) : null]) ?? '',
                subtitle: $order !== null
                    ? "Buyurtma puli mijozga qaytarilmagan · o'chirish {$days} kun kechikdi"
                    : "O'chirish {$days} kun kechikdi, sababi topilmadi: keyingi tungi ishda hal bo'ladi",
                href: $order !== null ? '/orders/' . $order->uuid : '/customers?deletion_request=' . $request->id,
                since: $this->iso($request->postponed_from),
                storeId: $order !== null ? (int) $order->store_id : null,
            );
        }

        return ['count' => $query->count(), 'items' => $items];
    }
}
