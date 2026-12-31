<?php

namespace App\Services\Store;

use App\Domain\Delivery\DistanceTariffs;
use App\Domain\Delivery\ZoneResolver;
use App\Domain\Marketplace\BranchHours;
use App\Domain\Partner\Pause\BranchPauses;
use App\Domain\Pos\Setup\PosSettings;
use App\Domain\StockPhoto\StockImports;
use App\Enums\BranchStatus;
use App\Features\Features;
use App\Models\Branch;
use App\Models\DeliveryZone;
use App\Models\Device;
use App\Models\Order;
use App\Models\Store;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Order\OrderQueryService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * P2-12: a store's branches as the partner web panel edits them (the fields of the panel's branch form, plus the
 * open/closed status ZoneResolver reads). One daily window of working hours per branch, in the store's timezone,
 * read by ZoneResolver::isBranchOpen (docs/ZONES.md, "Filial"): no hours = the store's, equal hours = round the clock,
 * closing before opening = overnight. Changes are audited (branch.*).
 */
class BranchService
{
    public const HOURS_PATTERN = '/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/';

    /** The audited and returned editable fields. */
    public const FIELDS = ['name', 'phone', 'address', 'region_id', 'district_id', 'latitude', 'longitude', 'radius_km', 'open_time', 'close_time', 'is_active', 'status'];

    /**
     * The money and journal tables with a branch_id that keep a branch from being deleted (deletionRefusal), besides
     * orders: every table under the tenant policy whose branch foreign key is NO ACTION (T5). audit_logs is not one:
     * its key stays ON DELETE SET NULL, the line keeps the store and a snapshot (delete).
     */
    public const HISTORY_TABLES = [
        'pos_shifts', 'cash_movements', 'booking_payments', 'banquet_payments', 'banquet_payment_entries', 'pos_tips', 'pos_qr_payments', 'staff_pay_statements',
        'customer_accounts', 'customer_account_entries', 'order_bills', 'pos_refunds', 'vouchers', 'voucher_entries', 'fiscal_receipts',
        // A2: the stock ledger of the branch (receipts, movements, balances)
        'stock_receipts', 'stock_movements', 'ingredient_stocks',
        // A3: counts, write-offs and the low-stock thresholds of the branch
        'stock_counts', 'stock_count_lines', 'stock_writeoffs', 'stock_thresholds',
    ];

    public const HISTORY_REFUSAL = "Filialda kassa smenalari yoki pul harakatlari tarixi bor, uni o'chirib bo'lmaydi. O'rniga uni faol emas qiling.";

    /**
     * Phase 7 (K1): the courier app's tables with a NO ACTION branch key (a courier's shifts, the deliveries, the
     * sync issues awaiting the staff; K2: the couriers' cash and earnings). Asked like HISTORY_TABLES, with a sentence of their own.
     */
    public const COURIER_TABLES = ['courier_shifts', 'deliveries', 'courier_sync_issues', 'courier_cash_entries', 'courier_cash_handovers', 'courier_earnings'];

    public const COURIER_REFUSAL = "Filialda kuryer smenalari yoki yetkazishlar tarixi bor, uni o'chirib bo'lmaydi. O'rniga uni faol emas qiling.";

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly ZoneResolver $zones,
        private readonly BranchPauses $pauses,
        private readonly DistanceTariffs $tariffs,
    ) {}

    /**
     * The region must be active and the district active and in that region (the branch's stored region when the
     * request leaves it out). Runs after the request's own rules (BranchController).
     *
     * @param  array<string, mixed>  $data  validated
     * @param  array<string, mixed>  $messages
     */
    public function validateLocation(array $data, ?Branch $branch, array $messages): void
    {
        $regionId = array_key_exists('region_id', $data) ? (int) $data['region_id'] : ($branch?->region_id !== null ? (int) $branch->region_id : null);

        Validator::make($data, [
            'region_id' => ['sometimes', Rule::exists('regions', 'id')->where('is_active', true)],
            'district_id' => [
                'sometimes',
                Rule::exists('districts', 'id')->where('is_active', true)->when($regionId !== null, fn ($rule) => $rule->where('region_id', $regionId)),
            ],
        ], $messages, self::attributeNames())->validate();
    }

    /**
     * @return array<string, string>
     */
    public static function attributeNames(): array
    {
        return [
            'name' => 'Filial nomi',
            'phone' => 'Telefon',
            'address' => 'Manzil',
            'region_id' => 'Viloyat',
            'district_id' => 'Tuman',
            'latitude' => 'Kenglik',
            'longitude' => 'Uzunlik',
            'radius_km' => 'Yetkazib berish radiusi',
            'open_time' => 'Ochilish vaqti',
            'close_time' => 'Yopilish vaqti',
            'is_active' => 'Faol',
            'status' => 'Holati',
        ];
    }

    /**
     * @param  array<string, mixed>  $data  validated
     */
    public function create(Store $store, array $data): Branch
    {
        $branch = new Branch(['store_id' => $store->id, 'status' => BranchStatus::ACTIVE, 'is_active' => true, 'radius_km' => 5]);
        // P6-11: a new branch starts in the store's format (its first branch's profile and that profile's till mode)
        $first = Branch::query()->where('store_id', $store->id)->orderBy('id')->first(['id', 'pos_settings']);
        if ($first !== null) {
            $profile = PosSettings::format($first->pos_settings)['profile'];
            $branch->pos_settings = ['profile' => $profile->value, 'modules' => [], 'mode' => $profile->defaultMode()];
        }
        $branch->fill($this->attributes($data))->save();

        $this->audit->record('branch.created', $branch, [], $this->snapshot($branch->refresh()), [], ['branch_id' => (int) $branch->id]);

        return $branch;
    }

    /**
     * One transaction under the branch's row lock, and the branch as it is then: a pause that began or ended since the
     * caller read it (Phase 8) must neither swallow the status a person sets nor be left out of the audit line. Another
     * status ends the branch's pause (Branch::updated, BranchPauses::statusChanged); so does `temporarily_closed`, the
     * word a paused branch already says: a caller that sends the status has chosen it, and it stands.
     *
     * @param  array<string, mixed>  $data  validated
     */
    public function update(Branch $branch, array $data): Branch
    {
        return DB::transaction(function () use ($branch, $data) {
            $now = BranchPauses::lock((int) $branch->store_id, (int) $branch->id) ?? throw (new ModelNotFoundException())->setModel(Branch::class, [$branch->id]);
            $branch->setRawAttributes($now->getAttributes(), true);
            $before = $this->snapshot($branch);
            $branch->fill($this->attributes($data))->save();
            if (($data['status'] ?? null) === BranchStatus::TEMPORARILY_CLOSED->value && $before['status'] === $data['status']) {
                $this->pauses->statusChanged($branch);
            }
            $after = $this->snapshot($branch->refresh());

            if ($before != $after) {
                $this->audit->record('branch.updated', $branch, $before, $after, [], ['branch_id' => (int) $branch->id]);
            }

            return $branch;
        });
    }

    /**
     * Why the branch may not be deleted from the API, or null. Its orders keep the books and reports right (deleting
     * would cut them loose), and a store always keeps one branch: such a branch is made inactive instead. P2-33: and
     * nothing may still be tied to it (referencesRefusal).
     */
    public function deletionRefusal(Branch $branch): ?string
    {
        if (Order::withTrashed()->where('branch_id', $branch->id)->exists()) {
            return "Filialda buyurtmalar bor, uni o'chirib bo'lmaydi. O'rniga uni faol emas qiling.";
        }
        // M4 stage 3 audit: a branch without a single order may still have shifts, cash movements, booking deposits,
        // banquet advances, tips, QR payments or pay statements. T5: and customer accounts, bills, refunds, vouchers
        // or fiscal receipts, whose branch_id the delete used to clear (ON DELETE SET NULL; NULL reads as "the whole
        // store"). All these foreign keys are NO ACTION now: the database would refuse the delete, this says why first
        foreach (self::HISTORY_TABLES as $table) {
            if (DB::table($table)->where('branch_id', $branch->id)->exists()) {
                return self::HISTORY_REFUSAL;
            }
        }
        foreach (self::COURIER_TABLES as $table) {
            if (DB::table($table)->where('branch_id', $branch->id)->exists()) {
                return self::COURIER_REFUSAL;
            }
        }
        if (!Branch::where('store_id', $branch->store_id)->whereKeyNot($branch->id)->exists()) {
            return "Restoranning yagona filialini o'chirib bo'lmaydi.";
        }

        return $this->referencesRefusal($branch);
    }

    /**
     * P2-33: what is still tied to the branch. Deleting it would set their branch_id to NULL (the foreign keys are
     * nullOnDelete), and NULL means "the whole store": the branch's manager would see every branch's orders and staff,
     * its terminals would serve every branch and its zones would deliver from any branch. Staff accounts, terminals
     * and personal devices not revoked, and delivery zones count.
     *
     * @return array{staff: int, devices: int, zones: int}
     */
    public function references(Branch $branch): array
    {
        return [
            'staff' => User::where('branch_id', $branch->id)->count(),
            'devices' => Device::where('branch_id', $branch->id)->whereNull('revoked_at')->count(),
            'zones' => DeliveryZone::where('branch_id', $branch->id)->count(),
        ];
    }

    /**
     * What stops with the branch when it is made inactive, asked before that: references() and its open orders (of the
     * marketplace and of the till).
     *
     * @return array{staff: int, devices: int, zones: int, open_orders: int}
     */
    public function attached(Branch $branch): array
    {
        return $this->references($branch) + [
            'open_orders' => Order::where('branch_id', $branch->id)->whereNotIn('status', array_map(fn ($status) => $status->value, OrderQueryService::TERMINAL_STATUSES))->count(),
        ];
    }

    /**
     * Why the branch may not be deleted while staff, devices or zones are tied to it (with the counts), or null (the
     * branch API's delete).
     */
    public function referencesRefusal(Branch $branch): ?string
    {
        $counts = $this->references($branch);
        $parts = array_filter([
            $counts['staff'] > 0 ? "{$counts['staff']} ta xodim" : null,
            $counts['devices'] > 0 ? "{$counts['devices']} ta ulangan qurilma" : null,
            $counts['zones'] > 0 ? "{$counts['zones']} ta yetkazib berish hududi" : null,
        ]);

        if ($parts === []) {
            return null;
        }

        return "Filialni o'chirib bo'lmaydi: unga " . implode(', ', $parts) . " biriktirilgan. "
            . "Avval xodimlarni boshqa filialga o'tkazing, qurilmalarni bekor qiling va hududlarni boshqa filialga "
            . "biriktiring yoki o'chiring. O'chirilsa ular butun restoranga tegishli bo'lib qolardi.";
    }

    /**
     * Deletes the branch. Null when it is gone, or why it could not be deleted. T5: deletionRefusal is asked first by
     * the caller, but an order, shift, bill, voucher or other row can be written for the branch between that check and
     * the delete; the foreign keys are NO ACTION, so the database refuses then (SQLSTATE 23503; 23001 is ON DELETE
     * RESTRICT's from PostgreSQL 18) and the answer is the refusal asked again (the sentence of what is there now).
     * Any other error is thrown on. The delete and its audit line are one transaction level: inside a caller's
     * transaction that is a savepoint, so the refusal leaves that transaction usable, and there is never a deleted
     * branch without its line.
     */
    public function delete(Branch $branch): ?string
    {
        $snapshot = $this->snapshot($branch);

        try {
            DB::transaction(function () use ($branch, $snapshot) {
                // A pause or a setting being written this moment (it holds the row) is committed before the look below.
                // The store's other branches, which may get this one's delivery numbers (handOver), in id order around
                // it: two deletions at once would otherwise wait for each other
                $others = fn (string $side) => Branch::query()->where('store_id', $branch->store_id)->where('id', $side, $branch->id)->orderBy('id')->lock('for key share')->pluck('id');
                $others('<');
                Branch::query()->whereKey($branch->id)->lockForUpdate()->first(['id']);
                $others('>');
                $this->tariffs->handOver($branch);
                // Phase 8: who gets the alarm of this branch's orders is a setting, not history: it goes with the branch;
                // so do its SMS settings, its pauses (the availability journal keeps when it was closed) and its delivery
                // prices (an order keeps the numbers it was priced with), and what was on its stop-list: it never sold anything
                foreach (['order_alert_subscriptions', 'partner_alert_settings', 'branch_pauses', 'branch_delivery_tariffs', 'stop_list_history'] as $table) {
                    DB::table($table)->where('branch_id', $branch->id)->delete();
                }
                // A receipt that was being entered from a photo, or was thrown away: one that was applied has its receipt, and the
                // branch its history
                StockImports::forget($branch);
                $branch->delete();

                // The row is gone: the log keeps the store and the branch's last state (branch_id would point nowhere)
                $this->audit->record('branch.deleted', $branch, $snapshot, [], [], ['store_id' => (int) $branch->store_id, 'branch_id' => null]);
            });
        } catch (QueryException $e) {
            if (!in_array((string) $e->getCode(), ['23503', '23001'], true)) {
                throw $e;
            }

            return $this->deletionRefusal($branch) ?? self::HISTORY_REFUSAL;
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    public function present(Branch $branch, ?Store $store = null, ?CarbonImmutable $now = null): array
    {
        // Phase 8 (H2-F): the hours the branch works by: without its own, the store's
        $hours = BranchHours::of($branch, $store);
        [$open, $close] = $hours === null ? [null, null] : [$this->hhmm($hours[0]), $this->hhmm($hours[1])];

        return [
            'id' => (int) $branch->id,
            'name' => (string) $branch->name,
            'phone' => $branch->phone,
            'address' => $branch->address,
            'region_id' => $branch->region_id !== null ? (int) $branch->region_id : null,
            'district_id' => $branch->district_id !== null ? (int) $branch->district_id : null,
            'latitude' => $branch->latitude,
            'longitude' => $branch->longitude,
            'radius_km' => (float) $branch->radius_km,
            'status' => $branch->status->value,
            'is_active' => (bool) ($branch->is_active ?? true),
            'working_hours' => [
                'open' => $open,
                'close' => $close,
                'all_day' => $hours === null,
                'overnight' => $hours !== null && $close < $open,
                'timezone' => \App\Support\StoreTimezone::of($store),
            ],
            // What checkout sees right now (ZoneResolver: status, is_active and the hours)
            'is_open_now' => $this->zones->isBranchOpen($branch, $now ?? CarbonImmutable::now(), $store),
            'created_at' => $branch->created_at?->toIso8601String(),
            'updated_at' => $branch->updated_at?->toIso8601String(),
        ];
    }

    /**
     * The branches of one store as the branch API answers them. Phase 8 (H2): with `pause` ({until}, or null: not
     * paused), only in a store with the partner app: no answer of another store changes.
     *
     * @param  iterable<Branch>  $branches
     * @return list<array<string, mixed>>
     */
    public function answers(iterable $branches, Store $store): array
    {
        $branches = collect($branches)->values();
        $answers = $branches->map(fn (Branch $branch) => $this->present($branch, $store));
        if (Features::enabledInRequest(Features::PARTNER_APP, (int) $store->id)) {
            $pauses = $this->pauses->open($branches->map(fn (Branch $branch) => (int) $branch->id)->all());
            $answers = $answers->map(fn (array $answer) => $answer + ['pause' => BranchPauses::shown($pauses[$answer['id']] ?? null)]);
        }

        return array_values($answers->all());
    }

    /**
     * @return array<string, mixed>
     */
    public function answer(Branch $branch, Store $store): array
    {
        return $this->answers([$branch], $store)[0];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function attributes(array $data): array
    {
        $data = array_intersect_key($data, array_flip(self::FIELDS));

        foreach (['open_time', 'close_time'] as $field) {
            if (array_key_exists($field, $data)) {
                $data[$field] = $data[$field] === null ? null : substr((string) $data[$field], 0, 5) . ':00';
            }
        }
        if (array_key_exists('status', $data)) {
            $data['status'] = BranchStatus::from((string) $data['status']);
        }
        foreach (['region_id', 'district_id'] as $field) {
            if (array_key_exists($field, $data) && $data[$field] !== null) {
                $data[$field] = (int) $data[$field];
            }
        }

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(Branch $branch): array
    {
        $values = $branch->only(self::FIELDS);
        $values['status'] = $branch->status->value;
        $values['open_time'] = $this->hhmm($branch->open_time);
        $values['close_time'] = $this->hhmm($branch->close_time);

        return $values;
    }

    private function hhmm(mixed $value): ?string
    {
        return $value === null || $value === '' ? null : substr((string) $value, 0, 5);
    }
}
