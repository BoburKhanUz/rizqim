<?php

namespace App\Domain\Agents\Pay;

use App\Domain\Agents\Enums\AgentEntryKind;
use App\Domain\Agents\Pay\Models\AgentEntry;
use App\Enums\OrderStatus;
use App\Services\Finance\LedgerService;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What RIZQIM kept of each order's commission, as the ledgers say it: booked at delivery, less what refunds gave back. Beside it what
 * was written for the agent, so that only the orders where the two differ are read. As the login role: orders of many stores.
 */
final class KeptCommission
{
    /** Orders read at a time: a first run has all of them to write */
    private const PAGE = 2000;

    /**
     * The orders of these stores whose share is not what it should be, or was never written. `written` null: nothing yet; else the agent and
     * the per cent of its first line stay. In pages by the order: of any number of them only one page is held.
     *
     * @param  array<int, int>  $stores  place id => store id
     * @param  CarbonInterface|null  $since  only orders whose money moved since; null: all
     * @param  int  $page  orders looked at for one of them
     * @return \Generator<int, Collection<int, \stdClass>> id, store_id, kept, delivered_at, given_back_at|null, and of what was written, null before it: written, lines, agent_id, contract_id, percent
     */
    public static function unsettled(array $stores, ?CarbonInterface $since, int $page = self::PAGE): \Generator
    {
        ['booked' => $booked, 'reversed' => $reversed, 'bindings' => $bindings] = LedgerService::commissionSql();
        $looked = DB::table('orders')->whereIn('orders.store_id', $stores);
        if ($since !== null) {
            $moved = fn (string $ledger): Builder => DB::table($ledger)->whereIn('store_id', $stores)->where('created_at', '>=', $since)->whereNotNull('order_id')->select('order_id');
            $looked->whereIn('orders.id', $moved('store_transactions')->union($moved('store_wallet_transactions')));
        }
        $orders = $looked->clone()->select('orders.id', 'orders.store_id')
            ->selectRaw("GREATEST({$booked} - {$reversed}, 0) AS kept", $bindings)
            ->selectRaw('(SELECT MIN(h.created_at) FROM order_status_histories h WHERE h.order_id = orders.id AND h.status = ?) AS delivered_at', [OrderStatus::DELIVERED->value])
            ->selectRaw('(SELECT MAX(r.created_at) FROM order_ledger_reversals r WHERE r.order_id = orders.id) AS given_back_at');
        $written = AgentEntry::query()->toBase()->where('kind', AgentEntryKind::SHARE)->whereIn('place_id', array_keys($stores))->groupBy('order_id')
            ->selectRaw('order_id, sum(amount) AS written, count(*) AS lines, (array_agg(agent_id ORDER BY id))[1] AS agent_id, (array_agg(contract_id ORDER BY id))[1] AS contract_id, (array_agg(percent ORDER BY id))[1] AS percent');

        for ($after = 0; $after !== null; $after = $last) {
            $last = $looked->clone()->where('orders.id', '>', $after)->orderBy('orders.id')->offset($page - 1)->limit(1)->value('orders.id');
            $within = fn (Builder $query, string $id): Builder => $query->where($id, '>', $after)->when($last !== null, fn (Builder $query) => $query->where($id, '<=', $last));

            yield DB::query()->fromSub($within($orders->clone(), 'orders.id'), 'o')->leftJoinSub($within($written->clone(), 'order_id'), 'e', 'e.order_id', '=', 'o.id')->whereNotNull('o.delivered_at')
                ->whereRaw('CASE WHEN e.lines IS NULL THEN o.kept > 0 ELSE e.written <> round(o.kept * e.percent / 100) END')
                ->orderBy('o.id')->get(['o.id', 'o.store_id', 'o.kept', 'o.delivered_at', 'o.given_back_at', 'e.written', 'e.lines', 'e.agent_id', 'e.contract_id', 'e.percent']);
        }
    }
}
