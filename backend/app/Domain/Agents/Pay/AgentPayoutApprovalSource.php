<?php

namespace App\Domain\Agents\Pay;

use App\Domain\Agents\Agents;
use App\Domain\Agents\Enums\AgentPayoutState;
use App\Domain\Agents\Pay\Models\AgentPayoutList;
use App\Enums\AdminPermission;
use App\Services\Admin\Attention\AttentionItem;
use App\Services\Admin\Today\Attention\TodayAttentionSource;

/** Bugun → "Diqqat talab qiladi": a list of the field agents' payouts that waits for a superadmin. */
class AgentPayoutApprovalSource extends TodayAttentionSource
{
    /** The superadmin's own, for nobody else can approve it. A role may be given it, so no sum is said here */
    public function permission(): AdminPermission
    {
        return AdminPermission::TEAM_MANAGE;
    }

    public function kind(): string
    {
        return 'agent_payout_approval';
    }

    public function label(): string
    {
        return "Agentlarga to'lov: tasdiq kutmoqda";
    }

    public function severity(): string
    {
        return 'warning';
    }

    public function collect(int $limit): array
    {
        if (!Agents::enabled()) {
            return ['count' => 0, 'items' => []];
        }
        $lists = Agents::rows(fn () => AgentPayoutList::query()->where('state', AgentPayoutState::PENDING->value)->with('maker:id,name')->orderBy('id')->get());

        return ['count' => $lists->count(), 'items' => array_values($lists->take($limit)->map(fn (AgentPayoutList $list) => new AttentionItem(
            kind: $this->kind(),
            severity: 'warning',
            title: "Agentlarga to'lov: {$list->period_from} – {$list->period_to}",
            subtitle: $this->join(["ro'yxatni tuzdi: {$list->maker->name}", 'superadmin tasdiqlashi kerak']),
            href: '/agents?tab=pay&list=' . $list->id,
            since: $this->iso($list->created_at),
        ))->all())];
    }
}
