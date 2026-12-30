<?php

namespace App\Domain\Pos\Orders;

use App\Domain\Fiscal\FiscalException;
use App\Domain\Fiscal\FiscalReadiness;
use App\Enums\FireMode;
use App\Enums\KitchenItemStatus;
use App\Enums\StopListSubject;
use App\Models\Branch;
use App\Models\BranchProductVariant;
use App\Models\MenuBatch;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\ProductVariant;
use App\Models\Store;
use App\Models\User;
use App\Services\Catalog\BatchService;
use App\Services\Catalog\ChannelMenu;
use App\Services\Catalog\MenuAvailability;
use App\Services\Catalog\OpenPots;
use App\Services\Order\OrderLineBuilder;
use App\Support\Quantity;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Prices and stores a round of POS lines (P3-12), with the same menu rules as a Mini App checkout (docs/MENU.md,
 * OrderLineBuilder): the variant's unit (whole pieces; kg/l at least min_quantity in quantity_step steps), modifiers
 * checked against the product's groups, the price of the order's channel (pos_hall / pos_takeaway, channel_prices),
 * the branch's stop-list and availability overrides, the variant stock and the kazan (menu_batches: the oldest open
 * batch of the variant or product that holds the line, else the newest one, past its count: OpenPots; "tugadi" when none is
 * open), and fiscal readiness (P3-11's
 * FiscalReadiness: no MXIK code, no sale in fiscal mode). Lines are never merged: each keeps its own note, seat and
 * firing.
 *
 * Runs inside the caller's transaction, after the order's row lock: variants are locked in id order, then batches in id
 * order, as checkout locks them, so a POS round and a Telegram checkout never deadlock.
 */
class PosLineBuilder
{
    public function __construct(
        protected OrderLineBuilder $lines,
        protected BatchService $batches,
        protected FiscalReadiness $fiscal,
        protected PosCourses $courses,
        protected PosWeights $weights,
    ) {}

    /**
     * Reads request items ({variant_id: uuid, quantity, modifiers?, note?, seat_no?, fire_mode?, due_at?, course_no?,
     * awaiting_weight?}) into lines. P6-21: `course_no` 1–9 (PosCourses holds a later course); P6-25: `awaiting_weight`
     * true|false (null: the product's weight_mode decides, PosWeights).
     *
     * @param  array<int, mixed>  $items
     * @return list<array{index: int, variant_uuid: string, quantity: Quantity, modifiers: array<string, int>, note: ?string, seat_no: ?int, fire_mode: FireMode, due_at: ?Carbon, course_no: ?int, awaiting_weight: ?bool}>
     */
    public function parse(array $items, FireMode $defaultFire): array
    {
        $parsed = $this->lines->parse($items);
        $items = array_values($items);

        $lines = [];
        foreach ($parsed as $line) {
            $item = is_array($items[$line['index']] ?? null) ? $items[$line['index']] : [];
            $note = isset($item['note']) && is_string($item['note']) && trim($item['note']) !== '' ? mb_substr(trim($item['note']), 0, 255) : null;
            $fire = isset($item['fire_mode']) ? FireMode::tryFrom((string) $item['fire_mode']) : null;
            try {
                $due = isset($item['due_at']) && is_string($item['due_at']) && $item['due_at'] !== '' ? Carbon::parse($item['due_at']) : null;
            } catch (\Throwable) {
                // Review P3-35: a due time that is no date is the request's mistake, never a server error
                throw ValidationException::withMessages(["items.{$line['index']}.due_at" => "Tayyor bo'lish vaqti noto'g'ri."]);
            }

            $course = isset($item['course_no']) && is_numeric($item['course_no']) ? (int) $item['course_no'] : null;
            if ($course !== null && ($course < 1 || $course > PosCourses::MAX_COURSE)) {
                throw ValidationException::withMessages(["items.{$line['index']}.course_no" => 'Kurs raqami 1 dan ' . PosCourses::MAX_COURSE . ' gacha.']);
            }
            $awaiting = $item['awaiting_weight'] ?? null;

            $lines[] = $line + [
                'note' => $note,
                'seat_no' => isset($item['seat_no']) ? (int) $item['seat_no'] : null,
                'fire_mode' => $fire ?? $defaultFire,
                'due_at' => $due,
                'course_no' => $course,
                'awaiting_weight' => $awaiting === null ? null : filter_var($awaiting, FILTER_VALIDATE_BOOL),
            ];
        }

        return $lines;
    }

    /**
     * Prices, checks and stores the lines on the order as round $roundNo, added by $actor; takes their stock and kazan
     * portions. Strict: any line that cannot be sold is a 422 for the whole round. Lenient (the automatic per-guest
     * items): such lines are left out and the rest is added.
     *
     * @param  list<array{index: int, variant_uuid: string, quantity: Quantity, modifiers: array<string, int>, note: ?string, seat_no: ?int, fire_mode: FireMode, due_at: ?Carbon, course_no?: ?int, awaiting_weight?: ?bool}>  $lines
     * @return Collection<int, OrderItem>
     *
     * @throws ValidationException
     */
    public function add(Order $order, Branch $branch, array $lines, int $roundNo, User $actor, bool $lenient = false): Collection
    {
        if ($lines === []) {
            return collect();
        }
        // P6-21: a later course is held until it is sent by its number
        $lines = $this->courses->prepare($order, $branch, $lines, !$lenient);
        // P6-34: an order for a later pickup holds its lines until its kitchen time (ScheduledPickup)
        $lines = \App\Domain\Pos\Takeaway\ScheduledPickup::prepare($order, $lines);

        return $this->take($order, $branch, $lines, $roundNo, $actor, $lenient, null);
    }

    /**
     * The checks, prices and takes of add(). With $into (one line, strict): nothing is created, the line $into (a
     * flagged held pre-order, addHeld) gets the price, the stock and the kazan portion instead (claim()).
     *
     * @param  list<array<string, mixed>>  $lines
     * @return Collection<int, OrderItem>
     */
    private function take(Order $order, Branch $branch, array $lines, int $roundNo, User $actor, bool $lenient, ?OrderItem $into): Collection
    {
        /** @var Store $store */
        $store = $order->store;
        $channelMenu = ChannelMenu::for((int) $order->store_id, $order->channel);

        // Review M2 (40P01): the variants (with the combos' part variants), then the batches, in id order (StockLocks)
        app(\App\Services\Catalog\StockLocks::class)->lock((int) $branch->id, array_map(fn (array $line) => (string) $line['variant_uuid'], $lines));
        $variants = ProductVariant::with('product')
            ->whereIn('uuid', array_values(array_unique(array_map(fn (array $line) => $line['variant_uuid'], $lines))))
            ->where('is_active', true)
            ->whereHas('product', fn ($query) => $query->where('store_id', $order->store_id)->where('status', 'active'))
            ->orderBy('id')
            ->lock(\App\Services\Catalog\StockLocks::mode())
            ->get()
            ->keyBy(fn (ProductVariant $variant) => strtolower((string) $variant->uuid));

        $stopList = $this->lines->stopList($branch, true);
        $hiddenOnBranch = BranchProductVariant::where('branch_id', $branch->id)
            ->whereIn('variant_id', $variants->pluck('id')->all())
            ->where('is_active', false)
            ->get(['variant_id', 'hidden_reason'])
            ->keyBy('variant_id');
        $modifierRules = $this->lines->modifierRules($variants->map(fn (ProductVariant $variant) => (int) $variant->product_id)->unique()->values()->all());

        // Per line: the variant exists and may be sold here, its quantity and modifiers are right
        $priced = [];
        $blocked = null;
        foreach ($lines as $line) {
            try {
                $variant = $variants->get($line['variant_uuid']);
                if ($variant === null) {
                    throw ValidationException::withMessages(["items.{$line['index']}.variant_id" => "Taom topilmadi yoki hozir sotilmaydi. Menyuni yangilang."]);
                }

                $this->assertSellable($variant, $channelMenu, $stopList, $hiddenOnBranch->get($variant->id));
                // P3-11: "MXIK'siz sotilmaydi" in fiscal mode (FiscalException, 422 `mxik_missing`)
                $this->fiscal->assertSellable($variant->product, $store);
                $this->lines->checkQuantity($variant, $line['quantity'], $line['index']);
                $modifiers = $this->lines->resolveModifiers(
                    $variant,
                    $line['modifiers'],
                    $modifierRules[(int) $variant->product_id] ?? [],
                    $stopList[StopListSubject::MODIFIER->value],
                    $line['index'],
                );

                // P6-31: a combo's picks checked and priced (its parts' deltas join the line's modifiers total)
                $combo = $this->combo($variant, $line, $branch, $stopList, $channelMenu, $blocked, true);
                $modifiersTotal = $combo !== null ? $modifiers['total']->plus($combo['delta']) : $modifiers['total'];

                $price = $channelMenu->priceOf($variant);
                $priced[] = $line + [
                    'variant' => $variant,
                    'price' => $price,
                    // P6-25: a dish weighed after it is chosen
                    'weight_basis' => $this->weights->basisFor($line, $variant, $branch, !$lenient),
                    'modifiers_snapshot' => $modifiers['snapshot'],
                    'modifiers_total' => $modifiersTotal,
                    'combo_parts' => $combo['parts'] ?? null,
                    'total' => $this->lines->lineTotal($price, $line['quantity'], $modifiersTotal, $variant->unit),
                ];
            } catch (ValidationException|FiscalException $e) {
                if (!$lenient) {
                    throw $e;
                }
            }
        }

        // The variant stock, against the round's combined quantity of each variant. A variant that is not under stock
        // control (stock NULL) is never refused for it
        $needed = [];
        foreach ($priced as $line) {
            $id = (int) $line['variant']->id;
            $needed[$id] = ($needed[$id] ?? Quantity::zero())->plus($line['quantity']);
        }
        foreach ($needed as $id => $quantity) {
            $variant = $variants->first(fn (ProductVariant $variant) => (int) $variant->id === $id);
            if ($variant !== null && $variant->stock !== null && Quantity::of($variant->stock)->isLessThan($quantity)) {
                if (!$lenient) {
                    throw $this->outOfStock($variant);
                }
                $priced = array_values(array_filter($priced, fn (array $line) => (int) $line['variant']->id !== $id));
            }
        }

        $priced = $this->assignBatches($priced, $branch, $lenient);
        if ($priced['lines'] === []) {
            return collect();
        }

        $created = collect();
        foreach ($priced['lines'] as $line) {
            /** @var ProductVariant $variant */
            $variant = $line['variant'];
            [$batch, $taken] = $line['batch'] ?? [null, null];

            $sold = [
                'product_name' => $variant->product->name,
                'variant_name' => $variant->name,
                'unit' => $variant->unit->value,
                'unit_price' => $line['price']->toString(),
                'modifiers' => $line['modifiers_snapshot'] ?: null,
                'modifiers_total' => $line['modifiers_total']->toString(),
                'total_price' => $line['total']->toString(),
                ...$this->fromBatch($batch, $line['quantity']->times(MenuAvailability::consumptionOf($variant)), $taken),
                // What the line takes from the variant stock below (null: the variant is not under stock control)
                'stock_taken' => $variant->stock !== null ? $line['quantity']->toString() : null,
                'set_parts' => app(\App\Domain\Pos\Menu\MealSets::class)->partsFor($variant), // P6-15: a kompleks keeps its parts
                'combo_parts' => $line['combo_parts'], // P6-31: a combo keeps its parts as sold
            ] + OrderItem::fiscalSnapshot($variant->product);
            if ($into !== null) {
                // Audit au3 H3: the flagged held line itself takes what a new line would
                $into->forceFill($sold + ['unavailable_reason' => null])->save();
                $created->push($into);
            } else {
                $created->push($this->createLine($order, $sold + [
                    'order_id' => $order->id,
                    'product_variant_id' => $variant->id,
                    'quantity' => $line['quantity']->toString(),
                    'kitchen_status' => KitchenItemStatus::PENDING->value,
                    'round_no' => $roundNo,
                    'fire_mode' => $line['fire_mode']->value,
                    'due_at' => $line['due_at'],
                    'note' => $line['note'],
                    'seat_no' => $line['seat_no'],
                    'added_by' => $actor->id,
                    // The guests' automatic choy-non (PosOrderService::autoGuestLines)
                    'auto_guest' => !empty($line['auto_guest']) ? true : null,
                ] + $this->restaurantFields($line)));
            }
            $this->comboParts($created->last(), $line['combo_parts']);

            // Conditional, as checkout: never below zero even if the row changed after it was read. Tracked rows only
            if ($variant->stock !== null) {
                $deducted = ProductVariant::whereKey($variant->id)
                    ->where('stock', '>=', $line['quantity']->toString())
                    ->decrement('stock', $line['quantity']->toString()); // @phpstan-ignore argument.type
                if ($deducted !== 1) {
                    throw $this->outOfStock($variant);
                }
            }
        }

        foreach ($priced['batches'] as $need) {
            if (!$this->batches->consume($need['batch'], $need['quantity'], $need['variants'])) {
                throw $this->soldOut($need['variants']->first());
            }
        }

        return $created;
    }

    /**
     * Audit au3 H3 (docs/POS_SPEC.md §6.4): the pre-ordered lines of a booking whose guests arrived ("Keldi"). The
     * order always opens: each line is added as add() adds it when its dish can be taken; a line that cannot be (the
     * kazan is short or closed, the stop list, no stock, a hidden dish, no MXIK code in fiscal mode) is still added,
     * held, at today's price, with NOTHING taken from the stock or the kazan and the reason on it
     * (`unavailable_reason`), so the staff see it. Sending such a line checks it again (claim()). Only a dish that is
     * not this store's at all is left out.
     *
     * Each line is tried under a savepoint of its own: a refused line leaves no half-taken stock behind.
     *
     * @param  list<array{index: int, variant_uuid: string, quantity: Quantity, modifiers: array<string, int>, note: ?string, seat_no: ?int, fire_mode: FireMode, due_at: ?Carbon, course_no?: ?int, awaiting_weight?: ?bool}>  $lines
     * @return Collection<int, OrderItem>
     */
    public function addHeld(Order $order, Branch $branch, array $lines, int $roundNo, User $actor): Collection
    {
        $created = collect();
        foreach ($lines as $line) {
            try {
                $created = $created->merge(\Illuminate\Support\Facades\DB::transaction(fn () => $this->add($order, $branch, [$line], $roundNo, $actor)));
            } catch (ValidationException|FiscalException $e) {
                $flagged = $this->flaggedLine($order, $line, $roundNo, $actor, $this->reasonOf($e));
                if ($flagged !== null) {
                    $created->push($flagged);
                }
            }
        }

        return $created;
    }

    /**
     * Audit au3 H3: a flagged held line (addHeld) is being sent: the checks of add() for it, now. Passed: the line gets
     * today's price, its stock and kazan portion are taken and the flag is cleared. Not passed: ValidationException /
     * FiscalException with the reason, nothing taken, the line as it was.
     */
    public function claim(OrderItem $item, Order $order, Branch $branch, User $actor): void
    {
        $modifiers = [];
        foreach ($item->modifiers ?? [] as $modifier) {
            $uuid = strtolower((string) ($modifier['uuid'] ?? ''));
            $modifiers[$uuid] = ($modifiers[$uuid] ?? 0) + (int) ($modifier['quantity'] ?? 1);
        }
        $variant = $item->product_variant_id !== null ? ProductVariant::withTrashed()->find($item->product_variant_id) : null;

        \Illuminate\Support\Facades\DB::transaction(fn () => $this->take($order, $branch, [[
            'index' => 0,
            'variant_uuid' => strtolower((string) $variant?->uuid),
            'quantity' => Quantity::of($item->getRawOriginal('quantity') ?? 0),
            'modifiers' => $modifiers,
            'note' => $item->note,
            'seat_no' => $item->seat_no,
            'fire_mode' => $item->fire_mode ?? FireMode::HOLD,
            'due_at' => $item->due_at,
            'course_no' => $item->course_no,
            'awaiting_weight' => null,
        ]], (int) $item->round_no, $actor, false, $item));
    }

    /**
     * A pre-ordered line that could not be taken: stored held with its reason, at today's price, nothing taken. Null
     * when the dish is not this store's (deleted for good or another store's).
     *
     * @param  array<string, mixed>  $line
     */
    private function flaggedLine(Order $order, array $line, int $roundNo, User $actor, string $reason): ?OrderItem
    {
        $variant = ProductVariant::withTrashed()
            ->with(['product' => fn ($query) => $query->withTrashed()])
            ->where('uuid', $line['variant_uuid'])
            ->whereHas('product', fn ($query) => $query->withTrashed()->where('store_id', $order->store_id))
            ->first();
        if ($variant === null || $variant->product === null) {
            return null;
        }

        // The chosen modifiers at today's price deltas, whatever the stop list says (the send checks them)
        $snapshot = [];
        $modifiersTotal = \App\Support\Money::zero();
        $rows = $line['modifiers'] === [] ? collect() : \App\Models\Modifier::withTrashed()
            ->with(['group' => fn ($query) => $query->withTrashed()])
            ->whereIn('uuid', array_keys($line['modifiers']))
            ->whereHas('group', fn ($query) => $query->withTrashed()->where('store_id', $order->store_id))
            ->get()
            ->keyBy(fn ($modifier) => strtolower((string) $modifier->uuid));
        foreach ($line['modifiers'] as $uuid => $count) {
            $row = $rows->get(strtolower((string) $uuid));
            if ($row === null) {
                continue;
            }
            $delta = \App\Support\Money::of($row->price_delta);
            $total = $delta->times($count);
            $modifiersTotal = $modifiersTotal->plus($total);
            $snapshot[] = [
                'id' => (int) $row->id,
                'uuid' => $row->uuid,
                'group_id' => (int) $row->modifier_group_id,
                'group_name' => $row->group?->name,
                'name' => $row->name,
                'price_delta' => $delta->toString(),
                'quantity' => $count,
                'total' => $total->toString(),
            ];
        }

        $price = ChannelMenu::for((int) $order->store_id, $order->channel)->priceOf($variant);

        return $this->createLine($order, [
            'order_id' => $order->id,
            'product_variant_id' => $variant->id,
            'product_name' => $variant->product->name,
            'variant_name' => $variant->name,
            'quantity' => $line['quantity']->toString(),
            'unit' => $variant->unit->value,
            'unit_price' => $price->toString(),
            'modifiers' => $snapshot ?: null,
            'modifiers_total' => $modifiersTotal->toString(),
            'total_price' => $this->lines->lineTotal($price, $line['quantity'], $modifiersTotal, $variant->unit)->toString(),
            // Nothing taken: no kazan, no stock (release() gives nothing back for it)
            'batch_id' => null,
            'batch_quantity' => null,
            'batch_taken' => null,
            'stock_taken' => null,
            'kitchen_status' => KitchenItemStatus::PENDING->value,
            'round_no' => $roundNo,
            'fire_mode' => FireMode::HOLD->value,
            'due_at' => $line['due_at'],
            'note' => $line['note'],
            'seat_no' => $line['seat_no'],
            'added_by' => $actor->id,
            'unavailable_reason' => mb_substr($reason, 0, 500),
        ] + OrderItem::fiscalSnapshot($variant->product));
    }

    /**
     * The first message of a refused line.
     */
    public function reasonOf(ValidationException|FiscalException $e): string
    {
        if ($e instanceof ValidationException) {
            foreach ($e->errors() as $messages) {
                foreach ($messages as $message) {
                    return (string) $message;
                }
            }
        }

        return $e->getMessage() !== '' ? $e->getMessage() : 'Hozir mavjud emas.';
    }

    /**
     * P3-31: stores a round a till sold offline (docs/POS_SPEC.md §5.3). The sale happened and the guest paid the
     * device's price, so nothing that could have changed meanwhile refuses it: the device's unit price (and modifier
     * prices) are kept (`price_source = offline_snapshot`), the stop-list, a hidden variant and the quantity rules are not
     * checked again, the variant stock and the kazan give what they still have (never below zero). Portions sold with
     * no kazan open any more go to the last closed one (menu_batches.oversold_quantity) and are flagged, missing stock is flagged. Only a
     * variant that is not this store's at all is refused (PosSyncException `variant_not_found`). Each line keeps the
     * device's id (`client_line_id`).
     *
     * Returns the new lines and the flags for the manager: `offline_price` (the device's price differs from today's),
     * `sold_while_unavailable` (stop-list, hidden or inactive), `oversold` (no open kazan), `stock_short`.
     *
     * P6-21 / P6-25: the device's course is kept while the module is on (dropped otherwise); a line waits for its weight
     * when the device says so (or by the product's default) and the module is on.
     *
     * @param  list<array{index: int, variant_uuid: string, quantity: Quantity, modifiers: array<string, int>, note: ?string, seat_no: ?int, fire_mode: FireMode, due_at: ?Carbon, course_no?: ?int, awaiting_weight?: ?bool, client_line_id?: ?string, unit_price?: ?\App\Support\Money, modifier_prices?: array<string, \App\Support\Money>}>  $lines
     * @return array{items: Collection<int, OrderItem>, flags: list<array<string, mixed>>}
     */
    public function addOffline(Order $order, Branch $branch, array $lines, int $roundNo, User $actor, ?Carbon $menuTakenAt = null): array
    {
        if ($lines === []) {
            return ['items' => collect(), 'flags' => []];
        }
        $lines = $this->courses->prepare($order, $branch, $lines, false);
        $lines = \App\Domain\Pos\Takeaway\ScheduledPickup::prepare($order, $lines); // P6-34

        $channelMenu = ChannelMenu::for((int) $order->store_id, $order->channel);
        // Review M2 (40P01): the variants (with the combos' part variants), then the batches, in id order (StockLocks)
        app(\App\Services\Catalog\StockLocks::class)->lock((int) $branch->id, array_map(fn (array $line) => (string) $line['variant_uuid'], $lines));
        $variants = ProductVariant::withTrashed()
            ->with(['product' => fn ($query) => $query->withTrashed()])
            ->whereIn('uuid', array_values(array_unique(array_map(fn (array $line) => $line['variant_uuid'], $lines))))
            ->whereHas('product', fn ($query) => $query->withTrashed()->where('store_id', $order->store_id))
            ->orderBy('id')
            ->lock(\App\Services\Catalog\StockLocks::mode())
            ->get()
            ->keyBy(fn (ProductVariant $variant) => strtolower((string) $variant->uuid));

        $stopList = $this->lines->stopList($branch, true);
        $hiddenOnBranch = BranchProductVariant::where('branch_id', $branch->id)
            ->whereIn('variant_id', $variants->pluck('id')->all())
            ->where('is_active', false)
            ->pluck('variant_id')
            ->flip();
        $modifierRows = $this->offlineModifiers($order, $lines);

        // Review P3-35: the prices the till may have had, from its menu snapshot (a day back when it did not say) on
        $from = $menuTakenAt !== null && $menuTakenAt->lt(now()) ? $menuTakenAt : now()->subHours(\App\Domain\Pos\Sync\PosSyncApplier::STALE_MENU_HOURS);
        $history = app(\App\Services\Catalog\PriceHistory::class);
        $variantPrices = $history->variantPrices($variants->pluck('id')->map(fn ($id) => (int) $id)->values()->all(), $order->channel, $from);
        $modifierPrices = $history->modifierPrices($modifierRows->pluck('id')->map(fn ($id) => (int) $id)->values()->all(), $from);
        $had = fn (array $prices, \App\Support\Money $price) => array_filter($prices, fn (\App\Support\Money $known) => $known->equals($price)) !== [];

        $flags = [];
        $priced = [];
        foreach ($lines as $line) {
            $variant = $variants->get($line['variant_uuid']);
            if ($variant === null || $variant->product === null) {
                throw new \App\Domain\Pos\Sync\PosSyncException('variant_not_found', "Taom topilmadi (menyudan butunlay o'chirilgan yoki boshqa restoranniki).", ['variant_id' => $line['variant_uuid']]);
            }

            $name = $this->lines->nameOf($variant);
            $unavailable = !$variant->is_active || $variant->trashed() || $variant->product->trashed() || $variant->product->status !== 'active'
                || $hiddenOnBranch->has($variant->id) || $channelMenu->isVariantHidden($variant)
                || array_key_exists((int) $variant->product_id, $stopList[StopListSubject::PRODUCT->value])
                || array_key_exists((int) $variant->id, $stopList[StopListSubject::VARIANT->value]);
            if ($unavailable) {
                $flags[] = ['flag' => 'sold_while_unavailable', 'line_id' => $line['client_line_id'] ?? null, 'name' => $name];
            }

            $current = $channelMenu->priceOf($variant);
            $device = $line['unit_price'] ?? null;
            $price = $device ?? $current;
            $source = 'offline_snapshot';
            if (!$price->equals($current)) {
                if ($had($variantPrices[(int) $variant->id] ?? [], $price)) {
                    $flags[] = ['flag' => 'offline_price', 'line_id' => $line['client_line_id'] ?? null, 'name' => $name, 'offline_price' => $price->toString(), 'current_price' => $current->toString()];
                } else {
                    // Review P3-35: a price the dish never had while the till's menu was taken: the server's applies
                    $flags[] = ['flag' => 'offline_price_mismatch', 'line_id' => $line['client_line_id'] ?? null, 'name' => $name, 'device_price' => $price->toString(), 'server_price' => $current->toString()];
                    $price = $current;
                    $source = 'online';
                }
            }

            $snapshot = [];
            $modifiersTotal = \App\Support\Money::zero();
            foreach ($line['modifiers'] as $uuid => $count) {
                /** @var \App\Models\Modifier $row */
                $row = $modifierRows->get(strtolower((string) $uuid));
                $serverDelta = \App\Support\Money::of($row->price_delta);
                $delta = ($line['modifier_prices'] ?? [])[strtolower((string) $uuid)] ?? $serverDelta;
                if (!$delta->equals($serverDelta) && !$had($modifierPrices[(int) $row->id] ?? [], $delta)) {
                    $flags[] = ['flag' => 'offline_price_mismatch', 'line_id' => $line['client_line_id'] ?? null, 'name' => "{$name}: {$row->name}", 'device_price' => $delta->toString(), 'server_price' => $serverDelta->toString()];
                    $delta = $serverDelta;
                    $source = 'online';
                }
                $total = $delta->times($count);
                $modifiersTotal = $modifiersTotal->plus($total);
                $snapshot[] = [
                    'id' => (int) $row->id,
                    'uuid' => $uuid,
                    'group_id' => (int) $row->modifier_group_id,
                    'group_name' => $row->group?->name,
                    'name' => $row->name,
                    'price_delta' => $delta->toString(),
                    'quantity' => $count,
                    'total' => $total->toString(),
                ];
            }

            // P6-31: the combo the till sold: its picks are kept (availability is not asked again), its deltas the server's
            $blocked = null;
            $combo = $this->combo($variant, $line, $branch, $stopList, $channelMenu, $blocked, false);
            if ($combo !== null) {
                $modifiersTotal = $modifiersTotal->plus($combo['delta']);
                $deviceDelta = $line['combo_delta'] ?? null;
                if ($deviceDelta instanceof \App\Support\Money && !$deviceDelta->equals($combo['delta'])) {
                    $flags[] = ['flag' => 'offline_price_mismatch', 'line_id' => $line['client_line_id'] ?? null, 'name' => "{$name}: kombo tanlovlari", 'device_price' => $deviceDelta->toString(), 'server_price' => $combo['delta']->toString()];
                    $source = 'online';
                }
            }

            $priced[] = $line + [
                'variant' => $variant,
                'price' => $price,
                'price_source' => $source,
                'weight_basis' => $this->weights->basisFor($line, $variant, $branch, false),
                'modifiers_snapshot' => $snapshot,
                'modifiers_total' => $modifiersTotal,
                'combo_parts' => $combo['parts'] ?? null,
                'total' => $this->lines->lineTotal($price, $line['quantity'], $modifiersTotal, $variant->unit),
            ];
        }

        // The kazan, as online: the oldest open batch that holds the line, else the newest one, past its count (which never
        // goes below zero). Oversold is only what was sold with none open any more
        $productIds = array_values(array_unique(array_map(fn (array $line) => (int) $line['variant']->product_id, $priced)));
        $open = MenuBatch::query()->where('branch_id', $branch->id)->whereIn('product_id', $productIds)->open()->orderBy('id')->lock(\App\Services\Catalog\StockLocks::mode())->get();
        $pots = new OpenPots($open);

        $created = collect();
        foreach ($priced as $line) {
            /** @var ProductVariant $variant */
            $variant = $line['variant'];
            $name = $this->lines->nameOf($variant);
            $need = $line['quantity']->times(MenuAvailability::consumptionOf($variant));
            [$batch, $taken] = $pots->takeForStaff($variant, $need) ?? [null, null];

            if ($batch !== null && $taken !== null) {
                if ($taken->isPositive() && !$this->batches->consume($batch, $taken, ProductVariant::where('product_id', $batch->product_id)->get(['id', 'product_id', 'batch_consumption']))) {
                    $taken = Quantity::zero();
                }
            } elseif ($variant->product->batch_tracked) {
                // No kazan open any more: the portions came from one that was closed meanwhile. The line is its (the yield
                // counts it), takes nothing from its count, and is not on the count again if it is reopened
                $last = MenuBatch::where('branch_id', $branch->id)->where('product_id', $variant->product_id)
                    ->where(fn ($query) => $query->whereNull('product_variant_id')->orWhere('product_variant_id', $variant->id))
                    ->latest('id')->lock(\App\Services\Catalog\StockLocks::mode())->first();
                if ($last !== null) {
                    $rest = Quantity::of($last->closed_left ?? 0)->minus($need);
                    $last->forceFill([
                        'oversold_quantity' => Quantity::of($last->oversold_quantity ?? 0)->plus($need)->toString(),
                        'closed_left' => $last->closed_left === null ? null : ($rest->isPositive() ? $rest : Quantity::zero())->toString(),
                    ])->save();
                    [$batch, $taken] = [$last, Quantity::zero()];
                }
                $flags[] = ['flag' => 'oversold', 'line_id' => $line['client_line_id'] ?? null, 'name' => $name, 'batch_id' => $last !== null ? (int) $last->id : null, 'quantity' => $need->toString()];
            }

            // The variant stock: what is there, never below zero. Not tracked (NULL): nothing to take, nothing short
            $left = ProductVariant::withTrashed()->whereKey($variant->id)->value('stock');
            $stockTaken = null;
            if ($left !== null) {
                $stock = Quantity::of($left);
                $deduct = $stock->isLessThan($line['quantity']) ? $stock : $line['quantity'];
                if ($deduct->isPositive()) {
                    ProductVariant::withTrashed()->whereKey($variant->id)->where('stock', '>=', $deduct->toString())->decrement('stock', $deduct->toString()); // @phpstan-ignore argument.type
                    $stockTaken = $deduct->toString();
                }
                if ($deduct->isLessThan($line['quantity'])) {
                    $flags[] = ['flag' => 'stock_short', 'line_id' => $line['client_line_id'] ?? null, 'name' => $name, 'quantity' => $line['quantity']->minus($deduct)->toString()];
                }
            }

            $created->push($this->createLine($order, [
                'order_id' => $order->id,
                'product_variant_id' => $variant->id,
                'product_name' => $variant->product->name,
                'variant_name' => $variant->name,
                'quantity' => $line['quantity']->toString(),
                'unit' => $variant->unit->value,
                'unit_price' => $line['price']->toString(),
                'modifiers' => $line['modifiers_snapshot'] ?: null,
                'modifiers_total' => $line['modifiers_total']->toString(),
                'total_price' => $line['total']->toString(),
                ...$this->fromBatch($batch, $need, $taken),
                'stock_taken' => $stockTaken,
                'set_parts' => app(\App\Domain\Pos\Menu\MealSets::class)->partsFor($variant), // P6-15: a kompleks keeps its parts
                'combo_parts' => $line['combo_parts'], // P6-31
                'kitchen_status' => KitchenItemStatus::PENDING->value,
                'round_no' => $roundNo,
                'fire_mode' => $line['fire_mode']->value,
                'due_at' => $line['due_at'],
                'note' => $line['note'],
                'seat_no' => $line['seat_no'],
                'added_by' => $actor->id,
                'client_line_id' => $line['client_line_id'] ?? null,
                'price_source' => $line['price_source'],
            ] + OrderItem::fiscalSnapshot($variant->product) + $this->restaurantFields($line)));
            $this->comboParts($created->last(), $line['combo_parts']);
        }

        return ['items' => $created, 'flags' => $flags];
    }

    /**
     * The modifiers an offline round names, by uuid, with their group (deleted ones too: the device sold them); only
     * this store's (review P3-35): one the store never had refuses the operation (PosSyncException
     * `modifier_not_found`), like an unknown variant.
     *
     * @param  list<array<string, mixed>>  $lines
     * @return Collection<string, \App\Models\Modifier>
     */
    private function offlineModifiers(Order $order, array $lines): Collection
    {
        $uuids = [];
        foreach ($lines as $line) {
            foreach (array_keys($line['modifiers']) as $uuid) {
                $uuids[] = strtolower((string) $uuid);
            }
        }
        if ($uuids === []) {
            return collect();
        }

        $rows = \App\Models\Modifier::withTrashed()
            ->with(['group' => fn ($query) => $query->withTrashed()])
            ->whereIn('uuid', array_values(array_unique($uuids)))
            ->whereHas('group', fn ($query) => $query->withTrashed()->where('store_id', $order->store_id))
            ->get()
            ->keyBy(fn ($modifier) => strtolower((string) $modifier->uuid));
        foreach (array_unique($uuids) as $uuid) {
            if (!$rows->has($uuid)) {
                throw new \App\Domain\Pos\Sync\PosSyncException('modifier_not_found', "Qo'shimcha topilmadi (menyudan butunlay o'chirilgan yoki boshqa restoranniki).", ['modifier_id' => $uuid]);
            }
        }

        return $rows;
    }

    /**
     * P6-31: the combo of a line's variant, its picks checked and priced (Combos::resolve); null for a plain dish. What
     * the branch cannot sell now is read once per round ($blocked), and only when a combo is on it.
     *
     * @param  array<string, mixed>  $line
     * @param  array<string, array<int, ?string>>  $stopList
     * @param  array{products: array<int, ?string>, variants: array<int, ?string>, modifiers: array<int, ?string>}|null  $blocked
     * @return array{parts: list<array<string, mixed>>, delta: \App\Support\Money}|null
     */
    private function combo(ProductVariant $variant, array $line, Branch $branch, array $stopList, ChannelMenu $menu, ?array &$blocked, bool $strict): ?array
    {
        $combos = app(\App\Domain\Pos\Menu\Combos::class);
        if (!isset($line['combo']) && !$combos->hasCombos((int) $branch->store_id)) {
            return null;
        }
        $blocked ??= $strict ? $combos->blockedFor($branch, $stopList, true) : ['products' => [], 'variants' => [], 'modifiers' => []];

        return $combos->resolve($variant, (array) ($line['combo'] ?? []), $blocked, $menu, (int) $line['index'], $strict);
    }

    /**
     * P6-31: the kitchen lines of a combo line just stored (one per part, each to its own station).
     *
     * @param  list<array<string, mixed>>|null  $parts
     */
    private function comboParts(?OrderItem $item, ?array $parts): void
    {
        if ($item !== null && $parts) {
            app(\App\Domain\Pos\Menu\ComboKitchen::class)->createParts($item, $parts);
        }
    }

    /**
     * P6-21 / P6-25: a line's course and, for a dish weighed later, `weight_status = awaiting` with its basis.
     *
     * @param  array<string, mixed>  $line
     * @return array<string, mixed>
     */
    private function restaurantFields(array $line): array
    {
        $basis = $line['weight_basis'] ?? null;

        return array_filter([
            'course_no' => $line['course_no'] ?? null,
            'weight_status' => $basis instanceof WeightBasis ? WeightStatus::AWAITING->value : null,
            'weight_basis' => $basis instanceof WeightBasis ? $basis->value : null,
        ], fn ($value) => $value !== null);
    }

    /**
     * P6-25: the real weight of a line (PosOrderService::setWeight, under the order's lock): the quantity, the line's
     * total at its own unit price and modifiers, and the variant stock moved by the difference (taken only from what is
     * there: the fish was weighed, the sale is never refused for the stock; a variant that is not under stock control
     * is left alone). When it weighed less, what the line took beyond its real weight goes back: `stock_taken` follows,
     * so a line sold without a count gives nothing back to a count the owner set afterwards. A line of a kazan the same:
     * `batch_quantity` is its new weight, the count moves only by what it takes more or no longer needs.
     */
    public function reweigh(OrderItem $item, Quantity $weight): void
    {
        $before = Quantity::of($item->getRawOriginal('quantity') ?? 0);
        $unit = $item->unit ?? \App\Enums\MenuUnit::KG;
        $total = $this->lines->lineTotal(\App\Support\Money::of($item->unit_price), $weight, \App\Support\Money::of($item->modifiers_total), $unit);

        if ($item->product_variant_id !== null) {
            $delta = $weight->minus($before);
            if ($delta->isPositive()) {
                // Not tracked (NULL): nothing to take
                $stock = Quantity::of(ProductVariant::withTrashed()->whereKey($item->product_variant_id)->value('stock') ?? 0);
                $take = $stock->isLessThan($delta) ? $stock : $delta;
                if ($take->isPositive()) {
                    ProductVariant::withTrashed()->whereKey($item->product_variant_id)->where('stock', '>=', $take->toString())->decrement('stock', $take->toString()); // @phpstan-ignore argument.type
                    $item->stock_taken = Quantity::of($item->stock_taken ?? 0)->plus($take)->toString();
                }
            } elseif ($delta->isLessThan(0) && $item->stock_taken !== null) {
                $held = Quantity::of($item->stock_taken);
                if ($weight->isLessThan($held)) {
                    $this->giveBack((int) $item->product_variant_id, $held->minus($weight));
                    $item->stock_taken = $weight->toString();
                }
            }
        }

        if ($item->batch_id !== null && $before->isPositive()) {
            $taken = $item->takenFromBatch();
            $need = Quantity::of(Quantity::of($item->batch_quantity ?? $before->toString())->toBigDecimal()->multipliedBy($weight->toBigDecimal())->dividedBy($before->toBigDecimal(), 3, \Brick\Math\RoundingMode::HalfUp));
            $batch = MenuBatch::whereKey($item->batch_id)->lock(\App\Services\Catalog\StockLocks::mode())->first();
            if ($need->isLessThan($taken)) {
                $this->batches->restore([(int) $item->batch_id => $taken->minus($need)]);
                $taken = $need;
            } elseif ($batch !== null && $batch->closed_at === null && $batch->left()->isPositive()) {
                $more = $need->minus($taken);
                $more = $batch->left()->isLessThan($more) ? $batch->left() : $more;
                if ($more->isPositive() && $this->batches->consume($batch, $more, ProductVariant::where('product_id', $batch->product_id)->get(['id', 'product_id', 'batch_consumption']))) {
                    $taken = $taken->plus($more);
                }
            }
            $item->forceFill(['batch_quantity' => $need->toString(), 'batch_taken' => $taken->isLessThan($need) ? $taken->toString() : null]);
        }

        $item->forceFill([
            'quantity' => $weight->toString(),
            'total_price' => $total->toString(),
        ]);
    }

    /**
     * Stores a line with its kitchen station (KitchenStationResolver, P3-13) from the start (review P3-35): a held
     * pre-order shows on its station's display before it is sent; sending resolves it again (the routes may have
     * changed meanwhile).
     *
     * @param  array<string, mixed>  $attributes
     */
    private function createLine(Order $order, array $attributes): OrderItem
    {
        $item = new OrderItem($attributes);
        $item->setRelation('order', $order);
        if (app()->bound(\App\Domain\Pos\Contracts\KitchenStationResolver::class)) {
            $item->station_id = app(\App\Domain\Pos\Contracts\KitchenStationResolver::class)->stationIdFor($item);
        }
        $item->save();

        return $item;
    }

    /**
     * Gives a voided line's stock and kazan portions back: what the line took when it was sold (`stock_taken`,
     * `batch_taken`), not its quantity. The stock once: the line holds none afterwards.
     */
    public function release(OrderItem $item): void
    {
        if ($item->product_variant_id !== null && $item->stock_taken !== null) {
            $this->giveBack((int) $item->product_variant_id, Quantity::of($item->stock_taken));
            OrderItem::withTrashed()->whereKey($item->id)->update(['stock_taken' => null]);
            $item->setAttribute('stock_taken', null)->syncOriginalAttribute('stock_taken');
        }

        if ($item->batch_id !== null) {
            $this->batches->restore([(int) $item->batch_id => $item->takenFromBatch()]);
        }
    }

    /**
     * Puts stock a line took back on its variant. A variant the owner has taken out of stock control meanwhile (NULL)
     * stays uncounted.
     */
    private function giveBack(int $variantId, Quantity $quantity): void
    {
        if ($quantity->isPositive()) {
            ProductVariant::withTrashed()->whereKey($variantId)->whereNotNull('stock')->increment('stock', $quantity->toString()); // @phpstan-ignore argument.type
        }
    }

    /**
     * What a line keeps of its kazan: the whole line as sold (`batch_quantity`: the yield counts it), and what the count
     * gave when that is less (`batch_taken`, null: all of it).
     *
     * @return array{batch_id: int|null, batch_quantity: string|null, batch_taken: string|null}
     */
    private function fromBatch(?MenuBatch $batch, Quantity $need, ?Quantity $taken): array
    {
        return [
            'batch_id' => $batch !== null ? (int) $batch->id : null,
            'batch_quantity' => $batch !== null ? $need->toString() : null,
            'batch_taken' => $batch !== null && $taken !== null && $taken->isLessThan($need) ? $taken->toString() : null,
        ];
    }

    /**
     * The open batch of each line and what it gives (OpenPots::takeForStaff), locked in id order: a till's line is never
     * refused for the count of an open batch. A batch-tracked product without one is "tugadi" (strict: 422; lenient: that
     * line is left out).
     *
     * @param  list<array<string, mixed>>  $lines
     * @return array{lines: list<array<string, mixed>>, batches: list<array{batch: MenuBatch, quantity: Quantity, variants: Collection<int, ProductVariant>}>}
     */
    private function assignBatches(array $lines, Branch $branch, bool $lenient): array
    {
        $productIds = array_values(array_unique(array_map(fn (array $line) => (int) $line['variant']->product_id, $lines)));
        $open = $productIds === [] ? collect() : MenuBatch::query()
            ->where('branch_id', $branch->id)
            ->whereIn('product_id', $productIds)
            ->open()
            ->orderBy('id')
            ->lock(\App\Services\Catalog\StockLocks::mode())
            ->get();

        $pots = new OpenPots($open);
        $kept = [];
        foreach ($lines as $line) {
            /** @var ProductVariant $variant */
            $variant = $line['variant'];
            $line['batch'] = $pots->takeForStaff($variant, $line['quantity']->times(MenuAvailability::consumptionOf($variant)));
            if ($line['batch'] === null && $variant->product->batch_tracked) {
                if (!$lenient) {
                    throw $this->soldOut($variant);
                }
                continue;
            }

            $kept[] = $line;
        }

        return ['lines' => $kept, 'batches' => $pots->needs()];
    }

    /**
     * @param  array<string, array<int, ?string>>  $stopList
     */
    private function assertSellable(ProductVariant $variant, ChannelMenu $channelMenu, array $stopList, ?BranchProductVariant $hidden): void
    {
        $name = $this->lines->nameOf($variant);

        if ($hidden !== null) {
            $reason = $hidden->hidden_reason ? " ({$hidden->hidden_reason})" : '';

            throw ValidationException::withMessages(['items' => "'{$name}' ushbu filialda vaqtincha mavjud emas{$reason}."]);
        }

        if ($channelMenu->isVariantHidden($variant)) {
            throw ValidationException::withMessages(['items' => "'{$name}' bu buyurtma turida sotilmaydi (zal yoki olib ketish)."]);
        }

        $products = $stopList[StopListSubject::PRODUCT->value];
        $variants = $stopList[StopListSubject::VARIANT->value];
        if (array_key_exists((int) $variant->product_id, $products) || array_key_exists((int) $variant->id, $variants)) {
            $reason = $variants[(int) $variant->id] ?? $products[(int) $variant->product_id] ?? null;

            throw ValidationException::withMessages(['items' => "'{$name}' stop-listda: hozir mavjud emas" . ($reason ? " ({$reason})" : '') . '.']);
        }
    }

    private function outOfStock(ProductVariant $variant): ValidationException
    {
        $unit = $variant->unit->isMeasured() ? $variant->unit->label() : 'ta';
        $left = Quantity::of($variant->stock)->format();

        return ValidationException::withMessages([
            'items' => "'{$this->lines->nameOf($variant)}' yetarli emas (qoldiq: {$left} {$unit}).",
        ]);
    }

    private function soldOut(ProductVariant $variant): ValidationException
    {
        return ValidationException::withMessages(['items' => "'{$this->lines->nameOf($variant)}' tugadi."]);
    }
}
