<?php

namespace App\Domain\Fleet\Payouts;

use App\Domain\Fleet\Enums\FleetPayoutState;
use App\Domain\Fleet\Models\FleetPayout;
use App\Domain\Fleet\Models\FleetPayoutList;
use App\Enums\AdminPermission;
use App\Services\Admin\Attention\AttentionItem;
use App\Services\Admin\Today\Attention\TodayAttentionSource;
use App\Support\Money;

/** Bugun → "Diqqat talab qiladi": a week's list of courier payouts that waits for another person. */
class FleetPayoutApprovalSource extends TodayAttentionSource
{
    public function permission(): AdminPermission
    {
        return AdminPermission::PAYOUTS_APPROVE;
    }

    public function kind(): string
    {
        return 'fleet_payout_approval';
    }

    public function label(): string
    {
        return "Kuryerlarga to'lov: tasdiq kutmoqda";
    }

    public function severity(): string
    {
        return 'warning';
    }

    public function collect(int $limit): array
    {
        if (!FleetPayouts::reachable()) {
            return ['count' => 0, 'items' => []];
        }
        $lists = FleetPayoutList::query()->where('state', FleetPayoutState::PENDING->value)->with(['maker:id,name', 'payouts:id,list_id,amount'])->orderBy('id')->get();

        return ['count' => $lists->count(), 'items' => array_values($lists->take($limit)->map(fn (FleetPayoutList $list) => new AttentionItem(
            kind: $this->kind(),
            severity: 'warning',
            title: $this->join(["Kuryerlarga to'lov", $this->money(Money::sum(...$list->payouts->map(fn (FleetPayout $payout) => $payout->amount))->toString())]) ?? '',
            subtitle: $this->join(["{$list->period_from} – {$list->period_to}", "ro'yxatni tuzdi: " . ($list->maker->name ?? '—'), 'boshqa xodim tasdiqlashi kerak']),
            href: '/delivery?tab=payouts&list=' . $list->id,
            since: $this->iso($list->created_at),
        ))->all())];
    }
}
