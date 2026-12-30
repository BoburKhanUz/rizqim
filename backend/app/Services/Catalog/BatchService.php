<?php

namespace App\Services\Catalog;

use App\Domain\Pos\Menu\BatchPlans;
use App\Domain\Pos\Menu\WriteOffReason;
use App\Domain\Pos\Shifts\BusinessDay;
use App\Events\Broadcast\MenuAvailabilityChangedBroadcast;
use App\Models\Branch;
use App\Models\MenuBatch;
use App\Models\MenuBatchWriteOff;
use App\Models\OrderItem;
use App\Models\PosShift;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Support\Quantity;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Batch / kazan stock (P1-21): staff open a batch (how much was cooked; a second one while the first still has food is
 * a second pot), correct what is left, and end it ("Tugadi"). Orders
 * take from it in CreateOrderAction and cancellations give back (OrderStatusService) under row locks, so concurrent
 * checkouts never sell more than is left. Every staff action is audited; availability changes are broadcast.
 */
class BatchService
{
    /** A pot started within these hours is still today's, also when the business day turned meanwhile (ofEarlierDay). */
    private const NIGHT_HOURS = 12;

    /** The same pot sent again within these seconds is the same press (openedJustNow). */
    private const REPEAT_SECONDS = 60;

    public function __construct(
        protected AuditLogger $audit,
    ) {}

    /**
     * A new pot ("qozon": one pot is one cooking), also while an earlier one of the dish still has food. In the same
     * transaction it ends the dish's empty pots (OpenPots::isEmpty) and those of an earlier day (yesterday's osh is not sold
     * with today's): the counts of the latter stay, nothing is written off. The same pot sent twice is opened once.
     *
     * @throws ValidationException
     */
    public function open(Branch $branch, Product $product, ?ProductVariant $variant, Quantity $produced, ?string $label, ?User $actor): MenuBatch
    {
        if ((int) $product->store_id !== (int) $branch->store_id || ($variant && (int) $variant->product_id !== (int) $product->id)) {
            throw ValidationException::withMessages(['product_id' => "Mahsulot bu filial restoraniga tegishli emas."]);
        }
        if (!$produced->isPositive()) {
            throw ValidationException::withMessages(['quantity' => "Miqdor noldan katta bo'lishi kerak."]);
        }

        $branch->loadMissing('store');

        $label = $label !== null && trim($label) !== '' ? mb_substr(trim($label), 0, 100) : null;

        return DB::transaction(function () use ($branch, $product, $variant, $produced, $label, $actor) {
            // One new pot of a dish at a time: a repeated request waits here and then sees the first one's pot
            Product::whereKey($product->id)->lock(StockLocks::mode())->first(['id']);

            // Pots are always locked in id order, as a sale locks them (StockLocks). A pot of the whole dish takes over
            // from any variant's; one variant's pot from that variant's, and from an earlier day's of the whole dish
            $earlier = MenuBatch::query()
                ->where('branch_id', $branch->id)
                ->where('product_id', $product->id)
                ->when($variant, fn ($query) => $query->where(fn ($query) => $query->where('product_variant_id', $variant->id)->orWhereNull('product_variant_id')))
                ->open()
                ->orderBy('id')
                ->lock(StockLocks::mode())
                ->get();
            $repeated = $this->openedJustNow($earlier, $variant, $produced, $label, $actor);
            if ($repeated !== null) {
                return $repeated;
            }
            $variants = ProductVariant::query()->where('product_id', $product->id)->get();
            $wholeDish = null;
            foreach ($earlier as $pot) {
                $takenOver = $variant === null || $pot->product_variant_id !== null;
                $empty = OpenPots::isEmpty($pot, $variants);
                if (($takenOver && $empty) || $this->ofEarlierDay($branch, $pot)) {
                    $this->end($pot, $actor, ['by_new_batch' => true], $empty);
                    $wholeDish = $takenOver ? $wholeDish : $pot;
                }
            }

            $batch = MenuBatch::create([
                'store_id' => $branch->store_id,
                'branch_id' => $branch->id,
                'product_id' => $product->id,
                'product_variant_id' => $variant?->id,
                'label' => $label,
                'quantity_produced' => $produced->toString(),
                'quantity_left' => $produced->toString(),
                'started_at' => now(),
                'opened_by' => $actor?->id,
            ]);

            $this->audit->record('menu.batch_opened', $batch, [], [], [
                'product' => $product->name,
                'variant' => $variant?->name,
                'quantity' => $produced->toNumber(),
                'label' => $batch->label,
            ], ['actor' => $actor, 'store_id' => (int) $branch->store_id, 'branch_id' => (int) $branch->id]);

            // P6-15: the plan "keyingi partiya HH:MM" this batch keeps is done
            app(BatchPlans::class)->started($batch);

            $this->announce($batch, true);
            if ($wholeDish !== null) {
                // The variants the new pot does not serve were sold from it
                $this->announce($wholeDish, !Product::whereKey($product->id)->value('batch_tracked'));
            }

            return $batch;
        });
    }

    /**
     * The pot the same person opened in the last minute with the same dish, variant, number and label, and that sold nothing
     * yet: a request sent again without an Idempotency-Key, not a second cooking.
     *
     * @param  Collection<int, MenuBatch>  $open  locked by the caller
     */
    private function openedJustNow(Collection $open, ?ProductVariant $variant, Quantity $produced, ?string $label, ?User $actor): ?MenuBatch
    {
        return $actor === null ? null : $open->last(fn (MenuBatch $pot) => (int) $pot->opened_by === (int) $actor->id
            && $pot->started_at >= now()->subSeconds(self::REPEAT_SECONDS)
            && ($pot->product_variant_id === null ? null : (int) $pot->product_variant_id) === ($variant === null ? null : (int) $variant->id)
            && $pot->label === $label
            && $produced->compareTo($pot->quantity_produced) === 0
            && $produced->compareTo($pot->left()) === 0
            && !OrderItem::withTrashed()->where('batch_id', $pot->id)->exists());
    }

    /**
     * Whether the pot is of an earlier day: of an earlier business day, and started more than 12 hours ago. A pot the
     * night shift opened at 23:00 or 04:30 is still sold from when the business day turns at 05:00.
     */
    private function ofEarlierDay(Branch $branch, MenuBatch $pot): bool
    {
        return $pot->started_at < now()->subHours(self::NIGHT_HOURS)
            && BusinessDay::of($branch, $pot->started_at) < BusinessDay::of($branch);
    }

    /**
     * Correct what is left (`left`, "Sanash"; it may be more than was written: the number written when the pot was opened
     * stays), or top up (`add`, installed apps: produced and left both grow).
     */
    public function adjust(MenuBatch $batch, ?Quantity $add, ?Quantity $left, ?string $reason, ?User $actor): MenuBatch
    {
        return DB::transaction(function () use ($batch, $add, $left, $reason, $actor) {
            /** @var MenuBatch $batch */
            $batch = MenuBatch::whereKey($batch->id)->lock(StockLocks::mode())->firstOrFail();
            if ($batch->closed_at !== null) {
                throw ValidationException::withMessages(['batch' => 'Yopilgan qozonni o\'zgartirib bo\'lmaydi.']);
            }

            $before = ['quantity_produced' => Quantity::normalize($batch->quantity_produced), 'quantity_left' => Quantity::normalize($batch->quantity_left)];
            $wasLeft = $batch->left();
            $produced = Quantity::of($batch->quantity_produced);
            $newLeft = $wasLeft;

            if ($add !== null) {
                if (!$add->isPositive()) {
                    throw ValidationException::withMessages(['add' => "Qo'shiladigan miqdor noldan katta bo'lishi kerak."]);
                }
                $produced = $produced->plus($add);
                $newLeft = $newLeft->plus($add);
            }
            if ($left !== null) {
                if ($left->compareTo(0) < 0) {
                    throw ValidationException::withMessages(['quantity_left' => "Qoldiq manfiy bo'lishi mumkin emas."]);
                }
                $newLeft = $left;
            }

            $batch->forceFill([
                'quantity_produced' => $produced->toString(),
                'quantity_left' => $newLeft->toString(),
                'sold_out_at' => $newLeft->isZero() ? ($batch->sold_out_at ?? now()) : null,
            ])->save();

            $this->audit->record('menu.batch_adjusted', $batch, $before, [
                'quantity_produced' => $produced->toNumber(),
                'quantity_left' => $newLeft->toNumber(),
            ], array_filter(['reason' => $reason !== null && trim($reason) !== '' ? trim($reason) : null]), ['actor' => $actor]);

            if ($wasLeft->compareTo($newLeft) !== 0) {
                $this->announce($batch, $newLeft->isPositive());
            }

            return $batch;
        });
    }

    /**
     * Ends a pot. `$empty` ("Tugadi"): the pot is empty whatever its count says; what the count still held becomes 0 in the
     * same step, neither written off nor "left". Without it the count stays.
     */
    public function close(MenuBatch $batch, ?User $actor, bool $empty = false): MenuBatch
    {
        return DB::transaction(function () use ($batch, $actor, $empty) {
            /** @var MenuBatch $batch */
            $batch = MenuBatch::whereKey($batch->id)->lock(StockLocks::mode())->firstOrFail();
            if ($batch->closed_at !== null) {
                return $batch;
            }

            $this->end($batch, $actor, $empty ? ['empty' => true] : [], $empty);

            // Closing a tracked product's last batch makes it "tugadi"; an untracked one is back to plain stock
            $tracked = (bool) Product::whereKey($batch->product_id)->value('batch_tracked');
            $this->announce($batch, !$tracked);

            return $batch;
        });
    }

    /**
     * Undoes a mistaken "Tugadi" or closing: the same pot is sold from again, with the count it had then and what cancels
     * gave back to it since. Never a pot of an earlier day (ofEarlierDay); an open one is left as it is.
     *
     * @throws ValidationException
     */
    public function reopen(MenuBatch $batch, ?User $actor): MenuBatch
    {
        return DB::transaction(function () use ($batch, $actor) {
            /** @var MenuBatch $batch */
            $batch = MenuBatch::whereKey($batch->id)->lock(StockLocks::mode())->firstOrFail();
            if ($batch->closed_at === null) {
                return $batch;
            }
            $branch = Branch::query()->with('store')->findOrFail($batch->branch_id);
            if ($this->ofEarlierDay($branch, $batch)) {
                throw ValidationException::withMessages(['batch' => "Avvalgi kunning qozonini qayta ochib bo'lmaydi. Yangi qozon oching."]);
            }

            $left = $batch->left()->plus($batch->closed_left ?? 0);
            $batch->forceFill([
                'closed_at' => null, 'closed_by' => null, 'closed_left' => null, 'quantity_left' => $left->toString(),
                'sold_out_at' => $left->isZero() ? ($batch->sold_out_at ?? now()) : null,
            ])->save();
            $this->audit->record('menu.batch_reopened', $batch, [], [], ['quantity_left' => $left->toNumber()], [
                'actor' => $actor, 'store_id' => (int) $batch->store_id, 'branch_id' => (int) $batch->branch_id,
            ]);
            $this->announce($batch, $left->isPositive());

            return $batch;
        });
    }

    /**
     * Ends the empty pots of earlier days (OpenPots::isEmpty, ofEarlierDay), so a new day's screen starts without them.
     * "Qozon bo'yicha" dishes only: with another dish the empty pot is what stops the sale. Scheduled hourly
     * (menu:close-empty-pots). Returns how many.
     */
    public function closeEmptyOfEarlierDays(): int
    {
        $closed = 0;
        $open = MenuBatch::query()->open()->where('started_at', '<', now()->subHours(self::NIGHT_HOURS))
            ->whereHas('product', fn ($query) => $query->where('batch_tracked', true))
            ->with(['branch.store', 'product.variants'])->lazyById(200);
        foreach ($open as $pot) {
            $variants = $pot->product->variants ?? collect();
            if ($pot->branch === null || !OpenPots::isEmpty($pot, $variants) || !$this->ofEarlierDay($pot->branch, $pot)) {
                continue;
            }
            $closed += DB::transaction(function () use ($pot, $variants) {
                $pot = MenuBatch::whereKey($pot->id)->open()->lock(StockLocks::mode())->first();
                if ($pot === null || !OpenPots::isEmpty($pot, $variants)) {
                    return 0;
                }
                $this->end($pot, null, ['day_over' => true], true);
                // The tills sold on from it at 0: "tugadi" for them now (unless another pot is open)
                $this->announce($pot, false);

                return 1;
            });
        }

        return $closed;
    }

    /**
     * Closes a pot the caller holds locked and audits it; telling the menus is the caller's. `$empty`: it ended empty (its
     * yield is known, LastYields); a rest on its count goes to closed_left.
     *
     * @param  array<string, bool>  $why
     */
    private function end(MenuBatch $batch, ?User $actor, array $why = [], bool $empty = false): void
    {
        $left = $batch->left();
        $batch->forceFill(['closed_at' => now(), 'closed_by' => $actor?->id]
            + ($empty ? ['quantity_left' => '0', 'closed_left' => $left->toString(), 'sold_out_at' => $batch->sold_out_at ?? now()] : []))->save();

        $this->audit->record('menu.batch_closed', $batch, [], [], [
            'quantity_produced' => Quantity::normalize($batch->quantity_produced),
            'quantity_left' => $left->toNumber(),
        ] + $why, ['actor' => $actor, 'store_id' => (int) $batch->store_id, 'branch_id' => (int) $batch->branch_id]);
    }

    /**
     * P6-15: takes unsold portions off an open batch with a reason ("hisobdan chiqarish"): quantity_left goes down (never
     * below zero, under the batch's row lock, so a sale and a write-off cannot both take the last portion), the amount
     * is kept as its own record (and as the batch's running `written_off_quantity`) for the Z report and the yield report.
     * `$close` also closes the batch (the end-of-day "write off the rest and close"). The unit is the batch's own.
     */
    public function writeOff(MenuBatch $batch, Quantity $quantity, WriteOffReason $reason, ?string $note, ?PosShift $shift, ?User $actor, bool $close = false, ?int $approvedBy = null): MenuBatchWriteOff
    {
        if (!$quantity->isPositive()) {
            throw ValidationException::withMessages(['quantity' => "Miqdor noldan katta bo'lishi kerak."]);
        }
        $note = $note !== null && trim($note) !== '' ? mb_substr(trim($note), 0, 255) : null;
        if ($reason === WriteOffReason::OTHER && $note === null) {
            throw ValidationException::withMessages(['note' => '"Boshqa sabab" tanlansa, izoh yozing.']);
        }

        return DB::transaction(function () use ($batch, $quantity, $reason, $note, $shift, $actor, $close, $approvedBy) {
            /** @var MenuBatch $batch */
            $batch = MenuBatch::whereKey($batch->id)->lock(StockLocks::mode())->firstOrFail();
            if ($batch->closed_at !== null) {
                throw ValidationException::withMessages(['batch' => "Qozon yopilgan: undagi taomni hisobdan chiqarib bo'lmaydi."]);
            }

            $wasLeft = $batch->left();
            if ($quantity->isGreaterThan($wasLeft)) {
                throw ValidationException::withMessages(['quantity' => "Qozonda faqat {$wasLeft->format()} qolgan: undan ko'p chiqarib bo'lmaydi."]);
            }
            $left = $wasLeft->minus($quantity);

            $branch = Branch::query()->with('store')->findOrFail($batch->branch_id);
            $variant = $batch->product_variant_id !== null
                ? ProductVariant::withTrashed()->find($batch->product_variant_id)
                : ProductVariant::query()->where('product_id', $batch->product_id)->orderBy('id')->first();

            $batch->forceFill([
                'quantity_left' => $left->toString(),
                'written_off_quantity' => Quantity::of($batch->written_off_quantity ?? 0)->plus($quantity)->toString(),
                'sold_out_at' => $left->isZero() ? ($batch->sold_out_at ?? now()) : null,
            ])->save();

            $writeOff = MenuBatchWriteOff::create([
                'store_id' => $batch->store_id,
                'branch_id' => $batch->branch_id,
                'menu_batch_id' => $batch->id,
                'product_id' => $batch->product_id,
                'product_variant_id' => $batch->product_variant_id,
                'quantity' => $quantity->toString(),
                'unit' => $variant?->unit->value ?? 'piece',
                'reason' => $reason->value,
                'note' => $note,
                'business_date' => BusinessDay::of($branch),
                'shift_id' => $shift?->id,
                'written_off_by' => $actor?->id,
            ]);

            $this->audit->record('menu.batch_written_off', $batch, [
                'quantity_left' => $wasLeft->toNumber(),
            ], [
                'quantity_left' => $left->toNumber(),
            ], array_filter([
                'quantity' => $quantity->toNumber(),
                'reason' => $reason->value,
                'note' => $note,
                'shift_id' => $shift?->id,
                'closed' => $close ?: null,
                // P6-19: the manager who approved a cashier's write-off with their PIN on the terminal
                'approved_by' => $approvedBy,
            ]), ['actor' => $actor, 'store_id' => (int) $batch->store_id, 'branch_id' => (int) $batch->branch_id]);

            if ($close) {
                $this->close($batch, $actor);
            } else {
                $this->announce($batch, $left->isPositive());
            }

            return $writeOff;
        });
    }

    /**
     * Takes $quantity from an open batch locked by the caller; false when not that much is left (a concurrent order
     * got there first). Marks the batch sold out and announces it when its variants can no longer be sold.
     *
     * @param  Collection<int, ProductVariant>  $variants  the variants the batch serves (for the announcement)
     */
    public function consume(MenuBatch $batch, Quantity $quantity, Collection $variants): bool
    {
        $before = Quantity::of(MenuBatch::whereKey($batch->id)->value('quantity_left') ?? 0);

        // Conditional, like the variant stock: never below zero even if the row changed after it was read
        $taken = MenuBatch::whereKey($batch->id)
            ->whereNull('closed_at')
            ->where('quantity_left', '>=', $quantity->toString())
            ->decrement('quantity_left', $quantity->toString()); // @phpstan-ignore argument.type
        if ($taken !== 1) {
            return false;
        }

        $after = $before->minus($quantity);
        if ($after->isZero()) {
            MenuBatch::whereKey($batch->id)->whereNull('sold_out_at')->update(['sold_out_at' => now()]);
        }

        $ended = $variants->filter(function (ProductVariant $variant) use ($before, $after) {
            $consumption = MenuAvailability::consumptionOf($variant);

            return !$before->isLessThan($consumption) && $after->isLessThan($consumption);
        });
        if ($ended->isNotEmpty()) {
            // Still on sale while another pot of the dish can give it
            $others = $this->otherPots($batch);
            $ended = $ended->reject(fn (ProductVariant $variant) => OpenPots::canGive($variant, $others));
        }
        if ($ended->isNotEmpty()) {
            event(new MenuAvailabilityChangedBroadcast((int) $batch->store_id, (int) $batch->branch_id, $ended->map(fn (ProductVariant $variant) => [
                'type' => 'variant',
                'id' => (int) $variant->id,
                'available' => false,
            ])->values()->all(), 'batch'));
        }

        return true;
    }

    /**
     * Gives a cancelled order's portions back to the batches they came from, never to another. A batch that was closed
     * since stays closed and is not sold from again; the portions stand in its count.
     * Batch id order, after the variants, like checkout locks them.
     *
     * @param  array<int, Quantity>  $quantities  batch id => quantity
     */
    public function restore(array $quantities): void
    {
        ksort($quantities);

        foreach ($quantities as $batchId => $quantity) {
            if (!$quantity->isPositive()) {
                continue;
            }

            // Locked once: whether it is open must not change between reading it and giving back
            $batch = MenuBatch::whereKey($batchId)->lock(StockLocks::mode())->first();
            if ($batch === null) {
                continue;
            }
            // Of a closed one sold_out_at stays: the pot had ended empty (LastYields)
            MenuBatch::whereKey($batchId)->increment('quantity_left', $quantity->toString(), $batch->closed_at === null ? ['sold_out_at' => null] : []); // @phpstan-ignore argument.type
            if ($batch->closed_at === null) {
                $this->announce($batch, true);
            }
        }
    }

    /**
     * menu.availability_changed for the variants the batch serves. `$available`: what the batch alone makes of them; when it
     * ended or ran out, another open pot of the dish decides.
     */
    private function announce(MenuBatch $batch, bool $available): void
    {
        $variants = ProductVariant::query()
            ->when($batch->product_variant_id !== null, fn ($query) => $query->whereKey($batch->product_variant_id), fn ($query) => $query->where('product_id', $batch->product_id))
            ->get(['id', 'product_id', 'batch_consumption']);
        $others = $available && $batch->closed_at === null ? collect() : $this->otherPots($batch);

        event(new MenuAvailabilityChangedBroadcast((int) $batch->store_id, (int) $batch->branch_id, $variants->map(fn (ProductVariant $variant) => [
            'type' => 'variant',
            'id' => (int) $variant->id,
            'available' => OpenPots::of($variant, $others)->isEmpty() ? $available : OpenPots::canGive($variant, $others),
        ])->values()->all(), 'batch'));
    }

    /**
     * The dish's other open pots on the branch.
     *
     * @return Collection<int, MenuBatch>
     */
    private function otherPots(MenuBatch $batch): Collection
    {
        return MenuBatch::query()->where('branch_id', $batch->branch_id)->where('product_id', $batch->product_id)
            ->whereKeyNot($batch->id)->open()->orderBy('id')->get()->toBase();
    }
}
