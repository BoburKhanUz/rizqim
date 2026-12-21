<?php

namespace App\Services\Admin\Marketing;

use App\Domain\Analytics\Customers\StoreCustomerRollup;
use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\PromoCode;
use App\Services\Promo\PromoCodeService;
use App\Support\Money;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * P4-31: Marketing -> Promo-kodlar (what PromoCodeResource of the old /superadmin panel did), with the usage numbers
 * that panel only hinted at.
 *
 * The rules are the order flow's own (PromoCodeService, called from CreateOrderAction): the code is stored upper case
 * and trimmed; a `percentage` code takes 0-100 % (with an optional cap in so'm), a `fixed` one a whole amount in so'm
 * (the order flow rounds it to whole so'm and ignores the cap); the minimum order amount, the total and the
 * per-customer limits, the expiry and the store are checked there, so the same fields are the ones edited here.
 *
 * "Used" (= redemptions) is what counts against the limits: orders with the code that are not cancelled, rejected or
 * refunded (PromoCode::RELEASED_ORDER_STATUSES). Once ANY order carries the code, what it gives is locked: the code
 * itself, its type, value, cap and store. Changing the discount under customers who already got the old one would
 * rewrite what the orders and the reports say; a new campaign is a new code. The limits, the minimum amount, the
 * expiry and on/off stay editable.
 */
class PromoCodes
{
    public const TYPES = ['percentage' => 'Foiz', 'fixed' => 'Belgilangan summa'];

    public const STATUSES = ['active' => 'Faol', 'inactive' => "O'chirilgan", 'expired' => 'Muddati tugagan', 'exhausted' => 'Limit tugagan'];

    /** Fields that cannot change once an order carries the code. */
    public const LOCKED_WHEN_USED = ['code', 'type', 'value', 'max_discount_amount', 'store_id'];

    /** effect(): how long a code's figures are kept, in seconds, and the cache key's prefix. */
    public const EFFECT_TTL = 120;

    public const EFFECT_CACHE = 'admin:promo-codes:effect:v1:';

    /** effect(): how long a request waits for another one computing the same codes, and how long that lock lives, in seconds. */
    public const EFFECT_WAIT = 5;

    public const EFFECT_LOCK = 30;

    public function __construct(
        private readonly PromoCodeService $codes,
    ) {}

    /**
     * @param  array{q?: string|null, status?: string|null, store_id?: int|null, sort?: string|null}  $filters
     */
    public function paginate(array $filters, int $perPage): LengthAwarePaginator
    {
        $now = now();
        $query = PromoCode::query()->with('store:id,name');

        if (($filters['q'] ?? null) !== null && $filters['q'] !== '') {
            $query->where('code', 'ilike', '%' . addcslashes($this->codes->normalize($filters['q']), '%_\\') . '%');
        }
        if (isset($filters['store_id'])) {
            $query->where('store_id', $filters['store_id']);
        }
        match ($filters['status'] ?? null) {
            'inactive' => $query->where('is_active', false),
            'expired' => $query->where('is_active', true)->whereNotNull('expires_at')->where('expires_at', '<=', $now),
            'exhausted' => $query->where('is_active', true)->where(fn (Builder $q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', $now))->whereRaw($this->exhaustedSql()),
            'active' => $query->where('is_active', true)->where(fn (Builder $q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', $now))->whereRaw('NOT (' . $this->exhaustedSql() . ')'),
            default => null,
        };

        match ($filters['sort'] ?? 'newest') {
            'code' => $query->orderBy('code'),
            'expiry' => $query->orderByRaw('expires_at IS NULL')->orderBy('expires_at')->orderByDesc('id'),
            default => $query->orderByDesc('id'),
        };

        return $query->paginate($perPage);
    }

    /**
     * @param  iterable<PromoCode>  $promos
     * @return list<array<string, mixed>>
     */
    public function rows(iterable $promos): array
    {
        $promos = collect($promos);
        $stats = $this->stats($promos->pluck('id')->map(fn ($id) => (int) $id)->all());
        $now = now();

        return $promos->map(fn (PromoCode $promo) => $this->present($promo, $stats[(int) $promo->id] ?? $this->emptyStats(), $now))->values()->all();
    }

    /**
     * @param  array<string, mixed>  $stats
     * @return array<string, mixed>
     */
    public function present(PromoCode $promo, array $stats, ?CarbonInterface $now = null): array
    {
        $status = $this->status($promo, (int) $stats['uses'], $now ?? now());

        return [
            'id' => (int) $promo->id,
            'code' => (string) $promo->code,
            'type' => (string) $promo->type,
            'type_label' => self::TYPES[$promo->type] ?? (string) $promo->type,
            'value' => $this->decimal($promo->value),
            'min_order_amount' => Money::of($promo->min_order_amount)->toString(),
            'max_discount_amount' => $promo->max_discount_amount === null ? null : Money::of($promo->max_discount_amount)->toString(),
            'usage_limit' => $promo->usage_limit,
            'per_user_limit' => $promo->per_user_limit,
            'store' => $promo->store ? ['id' => (int) $promo->store->id, 'name' => (string) $promo->store->name] : null,
            'is_active' => (bool) $promo->is_active,
            'expires_at' => MarketingTime::iso($promo->expires_at),
            'status' => $status,
            'status_label' => self::STATUSES[$status],
            'stats' => [
                'uses' => (int) $stats['uses'],
                'unique_customers' => (int) $stats['unique_customers'],
                'discount_total' => (string) $stats['discount_total'],
                'gmv' => (string) $stats['gmv'],
                // T4 step 18: customers whose first delivered order used the code, and those of them who came back
                // without a code inside 30 days (effect())
                'new_customers' => (int) ($stats['new_customers'] ?? 0),
                'returned_30d' => (int) ($stats['returned_30d'] ?? 0),
            ],
            // Any order (even a cancelled one) carries it: what it gives can no longer change
            'locked' => (bool) $stats['has_orders'],
            'created_at' => MarketingTime::iso($promo->created_at),
            'updated_at' => MarketingTime::iso($promo->updated_at),
        ];
    }

    /**
     * The code's card: the row and the last orders that used it.
     *
     * @return array<string, mixed>
     */
    public function card(PromoCode $promo): array
    {
        $promo->loadMissing('store:id,name');
        $row = $this->present($promo, $this->stats([(int) $promo->id])[(int) $promo->id] ?? $this->emptyStats());

        $orders = Order::query()
            ->where('promo_code_id', $promo->id)
            ->orderByDesc('id')
            ->limit(10)
            ->get(['id', 'uuid', 'status', 'discount', 'total_price', 'created_at'])
            ->map(fn (Order $order) => [
                'uuid' => (string) $order->uuid,
                'status' => $order->status->value,
                'discount' => Money::of($order->discount)->toString(),
                'total' => Money::of($order->total_price)->toString(),
                'created_at' => MarketingTime::iso($order->created_at),
            ])->all();

        return $row + ['recent_orders' => $orders];
    }

    /**
     * Usage per code in one query over the (promo_code_id, user_id) index: orders that count against the limits.
     * `has_orders` looks at every order, released ones too.
     *
     * @param  list<int>  $ids
     * T4 step 18: with what the code brought (effect()): `new_customers`, `returned_30d`.
     *
     * @return array<int, array{uses: int, unique_customers: int, discount_total: string, gmv: string, has_orders: bool, new_customers: int, returned_30d: int}>
     */
    public function stats(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $released = PromoCode::RELEASED_ORDER_STATUSES;
        $rows = DB::table('orders')
            ->whereNull('deleted_at')
            ->whereIn('promo_code_id', $ids)
            ->selectRaw('promo_code_id, COUNT(*) AS orders_all')
            ->selectRaw('COUNT(*) FILTER (WHERE status NOT IN (?, ?, ?)) AS uses', $released)
            ->selectRaw('COUNT(DISTINCT user_id) FILTER (WHERE status NOT IN (?, ?, ?)) AS customers', $released)
            ->selectRaw('COALESCE(SUM(discount) FILTER (WHERE status NOT IN (?, ?, ?)), 0) AS discount_total', $released)
            ->selectRaw('COALESCE(SUM(total_price) FILTER (WHERE status NOT IN (?, ?, ?)), 0) AS gmv', $released)
            ->groupBy('promo_code_id')
            ->get();

        $stats = [];
        // Only a code with an order can have brought anybody
        $effect = $this->effect($rows->map(fn (object $row) => (int) $row->promo_code_id)->all());
        foreach ($rows as $row) {
            $stats[(int) $row->promo_code_id] = [
                'uses' => (int) $row->uses,
                'unique_customers' => (int) $row->customers,
                'discount_total' => Money::of($row->discount_total)->toString(),
                'gmv' => Money::of($row->gmv)->toString(),
                'has_orders' => (int) $row->orders_all > 0,
            ] + $effect[(int) $row->promo_code_id];
        }

        return $stats;
    }

    /**
     * T4 step 18 (owner answer Q9): what a code brought, per code.
     * - `new_customers`: customers whose first ever delivered order on RIZQIM used the code;
     * - `returned_30d`: those of them who ordered again WITHOUT any promo code — a delivered order placed less than
     *   30 days after that first one.
     * Orders as the customer reports count them (App\Domain\Analytics\Customers\StoreCustomerRollup): the orders a
     * customer placed themselves (channels telegram and mobile; a POS order's user is the cashier), currently
     * delivered, not deleted; the first one is the earliest by created_at (then id), on any store. Counts only: no
     * personal data leaves this method.
     *
     * "As the orders stand now" (review P4), with what follows from it: the numbers are not a record of the past.
     * A refund (or a cancellation, a deletion) of the first order takes the customer out of the code's
     * `new_customers`, and their NEXT delivered order becomes the first — so they can then count as new for another
     * code, or for none; a first order still on its way counts for nobody until it is delivered, and an earlier
     * order delivered late (placed before, delivered after) takes its place. A customer is new for one code at most
     * at any moment, and `returned_30d` moves with the first order it is measured from. The usage numbers beside
     * them (stats(): uses, discount) count standing orders of every channel and status, so the two blocks are not
     * each other's parts.
     *
     * Live, from the orders (independent of the analytics switches), and kept EFFECT_TTL seconds per code
     * (cachedEffect; the ids of a page in one read). Review P3: computed under a lock per set of codes, so the
     * requests of a page opened by several people at once (or a cache that has just expired) wait for the one
     * computing and then read its result, instead of each running the query; a request that cannot get the lock in
     * EFFECT_WAIT seconds computes without it (the page never fails for a lock).
     *
     * @param  list<int>  $ids
     * @return array<int, array{new_customers: int, returned_30d: int}> every id of $ids
     */
    public function effect(array $ids): array
    {
        $ids = array_values(array_unique(array_map(fn (int|string $id): int => (int) $id, $ids)));
        $effect = $this->cachedEffect($ids);
        $missing = array_values(array_diff($ids, array_keys($effect)));
        if ($missing === []) {
            return $effect;
        }

        sort($missing);
        try {
            return $effect + Cache::lock(self::EFFECT_CACHE . 'lock:' . sha1(implode(',', $missing)), self::EFFECT_LOCK)->block(self::EFFECT_WAIT, function () use ($missing): array {
                // Whoever held the lock before has computed them
                $found = $this->cachedEffect($missing);
                $rest = array_values(array_diff($missing, array_keys($found)));

                return $found + ($rest === [] ? [] : $this->computeEffect($rest));
            });
        } catch (LockTimeoutException) {
            return $effect + $this->computeEffect($missing);
        }
    }

    /**
     * The codes of $ids whose effect() figures are in the cache, in one read.
     *
     * @param  list<int>  $ids
     * @return array<int, array{new_customers: int, returned_30d: int}>
     */
    private function cachedEffect(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $effect = [];
        $cached = Cache::many(array_map(fn (int $id): string => self::EFFECT_CACHE . $id, $ids));
        foreach ($ids as $id) {
            $entry = $cached[self::EFFECT_CACHE . $id] ?? null;
            if (is_array($entry) && isset($entry['new_customers'], $entry['returned_30d'])) {
                $effect[$id] = ['new_customers' => (int) $entry['new_customers'], 'returned_30d' => (int) $entry['returned_30d']];
            }
        }

        return $effect;
    }

    /**
     * effect() from the orders, for the codes $ids (none of them cached), written to the cache.
     *
     * One query. A customer is new for the code their FIRST delivered customer order carries, so the query goes by
     * customer, not by order: the customers of the codes — DISTINCT user_id of orders_promo_code_id_user_id_index,
     * which holds both columns (an index-only scan) — and for each one probe of orders_user_id_created_at_id_index
     * for their first delivered customer order (ORDER BY created_at, id LIMIT 1, in a LATERAL subquery); the
     * customer counts when that order carries one of the codes. A second probe of the same index looks for the
     * code-less order of the 30 days after it.
     *
     * Review P3: the earlier form asked, per order of the code, that no earlier delivered order exist (NOT EXISTS).
     * For a code with many orders PostgreSQL turned that into a hash anti-join over ALL delivered orders: a pass
     * over the whole orders table per request, growing with the table (0.28 s for a code on 10 % of 600 000 orders,
     * 0.84 s on 30 %). A LATERAL ... LIMIT 1 cannot be turned into a join: the cost is one index probe per customer
     * of the code whatever the table's size, and no pass over the table (AdminPromoEffectTest pins the two indexes).
     *
     * @param  list<int>  $ids
     * @return array<int, array{new_customers: int, returned_30d: int}> every id of $ids
     */
    private function computeEffect(array $ids): array
    {
        $delivered = OrderStatus::DELIVERED->value;
        // A customer order of the customer `u`, currently delivered
        $orders = fn (string $alias): QueryBuilder => DB::table("orders as {$alias}")
            ->whereColumn("{$alias}.user_id", 'u.user_id')
            ->where("{$alias}.status", $delivered)
            ->whereIn("{$alias}.channel", StoreCustomerRollup::CHANNELS)
            ->whereNull("{$alias}.deleted_at");
        $customers = DB::table('orders as o')->whereIn('o.promo_code_id', $ids)->select('o.user_id')->distinct();
        $first = $orders('e')
            ->whereNotNull('e.created_at')
            ->orderBy('e.created_at')
            ->orderBy('e.id')
            ->limit(1)
            ->select('e.id', 'e.created_at', 'e.promo_code_id');
        $again = $orders('r')
            ->whereNull('r.promo_code_id')
            ->whereRaw('(r.created_at, r.id) > (f.created_at, f.id)')
            ->whereRaw("r.created_at < f.created_at + interval '30 days'")
            ->selectRaw('1');

        $query = DB::query()
            ->fromSub($customers, 'u')
            ->joinLateral($first, 'f')
            ->whereIn('f.promo_code_id', $ids)
            ->groupBy('f.promo_code_id')
            ->selectRaw('f.promo_code_id, COUNT(*) AS new_customers')
            ->selectRaw("COUNT(*) FILTER (WHERE EXISTS ({$again->toSql()})) AS returned_30d", $again->getBindings());
        // The planner prices the probes far above what they cost and compiles the query (JIT) for it: 0.3–0.4 s of
        // compiling for 0.2–0.5 s of work on a popular code. Off for this statement only (SET LOCAL: it ends with
        // the transaction; safe behind PgBouncer's transaction pooling)
        $rows = DB::transaction(function () use ($query) {
            DB::statement('SET LOCAL jit = off');

            return $query->get();
        })->keyBy(fn (object $row) => (int) $row->promo_code_id);

        $effect = [];
        $entries = [];
        foreach ($ids as $id) {
            $row = $rows->get($id);
            $effect[$id] = ['new_customers' => (int) ($row->new_customers ?? 0), 'returned_30d' => (int) ($row->returned_30d ?? 0)];
            $entries[self::EFFECT_CACHE . $id] = $effect[$id];
        }
        Cache::putMany($entries, self::EFFECT_TTL);

        return $effect;
    }

    /**
     * @param  array<string, mixed>  $data  validated (the controller's rules)
     *
     * @throws MarketingException
     */
    public function create(array $data): PromoCode
    {
        $this->assertValueFits((string) $data['type'], (string) $data['value']);

        $attributes = $this->attributes($data);
        if ($attributes['type'] === 'fixed') {
            $attributes['max_discount_amount'] = null;
        }

        $promo = new PromoCode();
        $promo->forceFill($attributes + [
            'min_order_amount' => '0.00',
            'is_active' => true,
        ])->save();

        return $promo->refresh();
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws MarketingException
     */
    public function update(PromoCode $promo, array $data): PromoCode
    {
        // Review C#5: under the row lock checkout takes (PromoCodeService::find(..., true)), so no order is placed
        // with the old value between the check for orders below and the save
        return DB::transaction(function () use ($promo, $data) {
            $this->lock($promo);

            return $this->applyUpdate($promo, $data);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws MarketingException
     */
    private function applyUpdate(PromoCode $promo, array $data): PromoCode
    {
        $attributes = $this->attributes($data);
        $type = $attributes['type'] ?? $promo->type;
        $value = $attributes['value'] ?? $promo->value;

        if (array_key_exists('type', $attributes) || array_key_exists('value', $attributes)) {
            $this->assertValueFits((string) $type, (string) $value);
        }
        // A fixed code has no cap (the order flow ignores it): drop a stale one when the type changes
        if ($type === 'fixed' && (array_key_exists('type', $attributes) || array_key_exists('max_discount_amount', $attributes))) {
            $attributes['max_discount_amount'] = null;
        }

        $locked = $this->lockedChanges($promo, $attributes);
        if ($locked !== [] && $this->hasOrders($promo)) {
            throw new MarketingException(
                "Bu promo-koddan buyurtma berilgan, shuning uchun uning chegirmasini o'zgartirib bo'lmaydi. Yangi promo-kod yarating, eskisini o'chiring.",
                'promo_code_used',
                422,
                ['fields' => $locked],
            );
        }

        $promo->forceFill($attributes)->save();

        return $promo->refresh();
    }

    /**
     * Only a code nobody ordered with may be removed; any other is switched off instead (its orders keep pointing at it).
     *
     * @throws MarketingException
     */
    public function delete(PromoCode $promo): void
    {
        DB::transaction(function () use ($promo) {
            // Review C#5: the row lock checkout takes, so an order placed meanwhile is seen here
            $this->lock($promo);
            if ($this->hasOrders($promo)) {
                throw new MarketingException("Bu promo-koddan buyurtma berilgan, uni o'chirib bo'lmaydi. O'chirib qo'ying (faolsizlantiring).", 'promo_code_used', 409);
            }
            $promo->delete();
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function snapshot(PromoCode $promo): array
    {
        return [
            'promo' => (string) $promo->code,
            'type' => (string) $promo->type,
            'value' => $this->decimal($promo->value),
            'min_order_amount' => Money::of($promo->min_order_amount)->toString(),
            'max_discount_amount' => $promo->max_discount_amount === null ? null : Money::of($promo->max_discount_amount)->toString(),
            'usage_limit' => $promo->usage_limit,
            'per_user_limit' => $promo->per_user_limit,
            'store_id' => $promo->store_id,
            'is_active' => (bool) $promo->is_active,
            'expires_at' => MarketingTime::iso($promo->expires_at),
        ];
    }

    public function status(PromoCode $promo, int $uses, CarbonInterface $now): string
    {
        return match (true) {
            !$promo->is_active => 'inactive',
            $promo->expires_at !== null && $promo->expires_at->lte($now) => 'expired',
            $promo->usage_limit !== null && $uses >= $promo->usage_limit => 'exhausted',
            default => 'active',
        };
    }

    /**
     * The value must make sense for the type, as the order flow reads it.
     *
     * @throws MarketingException
     */
    public function assertValueFits(string $type, string $value): void
    {
        $amount = Money::of($value);
        if ($type === 'percentage' && ($amount->isLessThanOrEqualTo(0) || $amount->isGreaterThan(100))) {
            throw new MarketingException("Foiz 0 dan katta va 100 dan oshmasligi kerak.", 'invalid_value');
        }
        if ($type === 'fixed') {
            if ($amount->isLessThanOrEqualTo(0) || !$amount->equals($amount->roundTo(0))) {
                throw new MarketingException("Belgilangan chegirma butun so'm bo'lishi kerak (0 dan katta).", 'invalid_value');
            }
        }
    }

    /**
     * Locks the code's row for the rest of the transaction and takes its current values.
     */
    private function lock(PromoCode $promo): void
    {
        $current = PromoCode::query()->whereKey($promo->getKey())->lockForUpdate()->first();
        if ($current !== null) {
            $promo->setRawAttributes($current->getAttributes(), true);
        }
    }

    public function hasOrders(PromoCode $promo): bool
    {
        return Order::withTrashed()->where('promo_code_id', $promo->id)->exists();
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return list<string>
     */
    private function lockedChanges(PromoCode $promo, array $attributes): array
    {
        $changed = [];
        foreach (self::LOCKED_WHEN_USED as $field) {
            if (!array_key_exists($field, $attributes)) {
                continue;
            }
            $now = $attributes[$field];
            $was = $promo->getAttribute($field);
            $same = match ($field) {
                'value', 'max_discount_amount' => ($now === null || $was === null) ? $now === $was : Money::of($now)->equals(Money::of($was)),
                'store_id' => (($now === null) ? null : (int) $now) === (($was === null) ? null : (int) $was),
                default => (string) $now === (string) $was,
            };
            if (!$same) {
                $changed[] = $field;
            }
        }

        return $changed;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function attributes(array $data): array
    {
        $attributes = [];
        if (array_key_exists('code', $data)) {
            $attributes['code'] = $this->codes->normalize((string) $data['code']);
        }
        if (array_key_exists('type', $data)) {
            $attributes['type'] = (string) $data['type'];
        }
        foreach (['value', 'min_order_amount'] as $field) {
            if (array_key_exists($field, $data)) {
                $attributes[$field] = Money::of((string) $data[$field])->toString();
            }
        }
        if (array_key_exists('max_discount_amount', $data)) {
            $attributes['max_discount_amount'] = $data['max_discount_amount'] === null ? null : Money::of((string) $data['max_discount_amount'])->toString();
        }
        foreach (['usage_limit', 'per_user_limit', 'store_id'] as $field) {
            if (array_key_exists($field, $data)) {
                $attributes[$field] = $data[$field] === null ? null : (int) $data[$field];
            }
        }
        if (array_key_exists('is_active', $data)) {
            $attributes['is_active'] = (bool) $data['is_active'];
        }
        if (array_key_exists('expires_at', $data)) {
            $attributes['expires_at'] = $data['expires_at'];
        }

        return $attributes;
    }

    /**
     * @return array{uses: int, unique_customers: int, discount_total: string, gmv: string, has_orders: bool}
     */
    private function emptyStats(): array
    {
        return ['uses' => 0, 'unique_customers' => 0, 'discount_total' => '0.00', 'gmv' => '0.00', 'has_orders' => false, 'new_customers' => 0, 'returned_30d' => 0];
    }

    private function decimal(mixed $value): string
    {
        return number_format((float) $value, 2, '.', '');
    }

    private function exhaustedSql(): string
    {
        $released = "'" . implode("', '", PromoCode::RELEASED_ORDER_STATUSES) . "'";

        return "promo_codes.usage_limit IS NOT NULL AND (SELECT COUNT(*) FROM orders WHERE orders.promo_code_id = promo_codes.id AND orders.deleted_at IS NULL AND orders.status NOT IN ({$released})) >= promo_codes.usage_limit";
    }
}
