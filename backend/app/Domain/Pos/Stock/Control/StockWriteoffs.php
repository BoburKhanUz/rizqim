<?php

namespace App\Domain\Pos\Stock\Control;

use App\Domain\Pos\Billing\PosActionException;
use App\Domain\Pos\Stock\StockBalances;
use App\Domain\Pos\Stock\StockLedger;
use App\Domain\Pos\Stock\StockPosting;
use App\Enums\MenuUnit;
use App\Enums\StockMovementKind;
use App\Enums\StockWasteReason;
use App\Models\Branch;
use App\Models\Ingredient;
use App\Models\StockWriteoff;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Brick\Math\BigDecimal;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;

/**
 * Wave A3 (nazorat, design 3.3; owner decision 3, 23.12.2026): the manual write-off ("hisobdan chiqarish") of raw
 * ingredients: spoiled, expired, spilled, eaten by the staff. The person names a reason and types QUANTITIES only,
 * never a sum. Every line becomes a `waste` row of the ledger (StockLedger, the only writer) at once; nothing is
 * ever edited: a wrong write-off is voided, which posts the exact negation of its rows.
 *
 * - A row is valued at the branch's average, else the ingredient's journal price, else nothing. The average does not
 *   change, neither by the write-off nor by its void.
 * - The balance may go below zero: shown, never refused. One form guard: lines that take more of an ingredient than
 *   the branch holds (while it holds any) answer 422 `large_writeoff` until the form sends `confirm`.
 * - Stamped server-now, idempotent by the caller's key (UNIQUE with the store), serialized with the sweeper by the
 *   store's ledger lock, waited for at most LOCK_WAIT_MS (409 `stock_busy`).
 * - Who may: create is stock.manage, void is stock.adjust; the caller checks. Nothing here is asked on the sale path.
 */
final class StockWriteoffs
{
    public const MAX_LINES = 50;

    /** The most base units (kg, l, pieces) one line may take: a typing guard */
    public const MAX_QUANTITY = StockQuantity::MAX;

    /** How long a write-off waits for the store's ledger lock, in milliseconds */
    public const LOCK_WAIT_MS = 3000;

    /** stock_movements.seq of a void's reversal row = this + the seq of the line it reverses */
    public const VOID_SEQ = 100;

    public function __construct(
        private readonly StockLedger $ledger,
        private readonly StockBalances $balances,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Writes ingredients off in $branch.
     *
     * $data: {reason, note?, confirm?, lines: [{ingredient_id, quantity, unit}]}. `reason` is one of
     * StockWasteReason::manualValues(); `note` is required with `other`; `quantity` is the string the client sent.
     *
     * 422 (ValidationException): `reason`, `note`, `lines`, `lines.N.ingredient_id | quantity | unit`. 422
     * `large_writeoff` (PosActionException, context `lines`: the indexes of the lines) until `confirm` is true. 409
     * `idempotency_key_reused`, 409 `stock_busy`.
     *
     * @param  array<string, mixed>  $data
     * @return array{writeoff: StockWriteoff, replayed: bool}
     */
    public function create(Branch $branch, array $data, string $idempotencyKey, User $actor): array
    {
        $storeId = (int) $branch->store_id;
        $idempotencyKey = strtolower($idempotencyKey);
        if (($replay = $this->replay($storeId, (int) $branch->id, $idempotencyKey)) !== null) {
            return ['writeoff' => $replay, 'replayed' => true];
        }

        $reason = is_string($data['reason'] ?? null) ? StockWasteReason::tryFrom($data['reason']) : null;
        if ($reason === null || !$reason->isManual()) {
            throw ValidationException::withMessages(['reason' => 'Hisobdan chiqarish sababini tanlang.']);
        }
        $note = self::text($data['note'] ?? null);
        if ($reason->needsNote() && $note === null) {
            throw ValidationException::withMessages(['note' => '"' . $reason->label() . '" uchun izoh yozing.']);
        }
        $lines = $this->lines($storeId, array_values((array) ($data['lines'] ?? [])));
        $confirmed = ($data['confirm'] ?? false) === true;

        try {
            return $this->ledger->locked($storeId, function () use ($storeId, $branch, $reason, $note, $lines, $confirmed, $idempotencyKey, $actor) {
                // The same key sent twice at once: the second request waited for the lock and finds the first one's write-off
                if (($replay = $this->replay($storeId, (int) $branch->id, $idempotencyKey)) !== null) {
                    return ['writeoff' => $replay, 'replayed' => true];
                }
                $ids = array_map(fn (array $line) => (int) $line['ingredient']->id, $lines);
                if (!$confirmed) {
                    $this->refuseLarge($storeId, (int) $branch->id, $lines);
                }
                $costs = $this->balances->unitCosts($storeId, (int) $branch->id, $ids);
                $now = now()->startOfSecond();

                $writeoff = StockWriteoff::create([
                    'store_id' => $storeId,
                    'branch_id' => $branch->id,
                    'reason' => $reason,
                    'note' => $note,
                    'idempotency_key' => $idempotencyKey,
                    'written_at' => $now,
                    'created_by' => $actor->id,
                ]);

                $postings = [];
                foreach ($lines as $seq => $line) {
                    $ingredientId = (int) $line['ingredient']->id;
                    $postings[] = StockPosting::waste((int) $branch->id, $ingredientId, $line['quantity'], (int) $writeoff->id, $now, $seq, $costs[$ingredientId] ?? null, (int) $actor->id);
                }
                $this->ledger->post($storeId, $postings, $now);

                $this->audit->record(
                    'stock.written_off',
                    $writeoff,
                    [],
                    ['reason' => $reason->value, 'lines' => count($lines)],
                    [
                        'writeoff' => (string) $writeoff->uuid,
                        'reason' => $reason->value,
                        'note' => $note,
                        'confirmed' => $confirmed,
                        // Quantities only: what it was worth is on the ledger rows, for those who may see costs
                        'lines' => array_map(fn (array $line) => [
                            'ingredient' => (string) $line['ingredient']->name,
                            'quantity' => $line['quantity'],
                            'unit' => $line['ingredient']->base_unit instanceof MenuUnit ? $line['ingredient']->base_unit->value : null,
                        ], $lines),
                    ],
                    ['actor' => $actor, 'store_id' => $storeId, 'branch_id' => (int) $branch->id],
                );

                return ['writeoff' => $writeoff, 'replayed' => false];
            }, self::LOCK_WAIT_MS);
        } catch (UniqueConstraintViolationException $e) {
            // The backstop (UNIQUE store_id + idempotency_key): the other request's write-off is this one's answer
            if (($replay = $this->replay($storeId, (int) $branch->id, $idempotencyKey)) !== null) {
                return ['writeoff' => $replay, 'replayed' => true];
            }
            throw $e;
        }
    }

    /**
     * Voids a write-off: posts the exact negation of each of its rows (`waste`, positive, the row's own unit cost)
     * and marks the header. A write-off already voided is answered as it is (`already` true): nothing is written
     * twice. The average is not touched.
     *
     * 422 `reason`; 409 `stock_busy`.
     *
     * @return array{writeoff: StockWriteoff, already: bool}
     */
    public function void(StockWriteoff $writeoff, string $reason, User $actor): array
    {
        $storeId = (int) $writeoff->store_id;
        $reason = mb_substr(trim($reason), 0, 255);
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => 'Bekor qilish sababini yozing.']);
        }

        return $this->ledger->locked($storeId, function () use ($storeId, $writeoff, $reason, $actor) {
            $writeoff = StockWriteoff::where('store_id', $storeId)->whereKey($writeoff->id)->lockForUpdate()->firstOrFail();
            if ($writeoff->isVoided()) {
                return ['writeoff' => $writeoff, 'already' => true];
            }

            $now = now()->startOfSecond();
            $postings = [];
            foreach ($this->ledger->writeoffRows($storeId, (int) $writeoff->id) as $row) {
                if ($row->kind === StockMovementKind::WASTE && BigDecimal::of((string) $row->quantity)->isNegative()) {
                    $postings[] = StockPosting::voidWaste($row, self::VOID_SEQ + (int) $row->seq, (int) $actor->id, $reason, $now);
                }
            }
            $this->ledger->post($storeId, $postings, $now);

            $writeoff->forceFill(['voided_at' => $now, 'voided_by' => $actor->id, 'void_reason' => $reason])->save();

            $this->audit->record(
                'stock.writeoff_voided',
                $writeoff,
                ['voided' => false],
                ['voided' => true],
                ['writeoff' => (string) $writeoff->uuid, 'reason' => $reason, 'written_off_for' => $writeoff->reason->value, 'lines' => count($postings)],
                ['actor' => $actor, 'store_id' => $storeId, 'branch_id' => (int) $writeoff->branch_id],
            );

            return ['writeoff' => $writeoff, 'already' => false];
        }, self::LOCK_WAIT_MS);
    }

    /**
     * How many write-offs were written in the branch from $from (included) to $to (excluded) and not voided since:
     * a number of documents, for the nightly message. No quantity, no money.
     */
    public function written(int $storeId, int $branchId, CarbonInterface $from, CarbonInterface $to): int
    {
        return StockWriteoff::where('store_id', $storeId)->where('branch_id', $branchId)
            ->where('written_at', '>=', $from)->where('written_at', '<', $to)->whereNull('voided_at')->count();
    }

    /** The write-off this key already made in the store; another branch's key is a client bug, not a replay. */
    private function replay(int $storeId, int $branchId, string $key): ?StockWriteoff
    {
        $writeoff = StockWriteoff::where('store_id', $storeId)->where('idempotency_key', $key)->first();
        if ($writeoff instanceof StockWriteoff && (int) $writeoff->branch_id !== $branchId) {
            throw PosActionException::conflict('idempotency_key_reused', 'Bu kalit boshqa yozuv uchun ishlatilgan. Sahifani yangilab, qaytadan kiriting.');
        }

        return $writeoff;
    }

    /**
     * The lines as they will be posted: the ingredient and the quantity in its base unit (6 decimals, above zero).
     *
     * @param  list<mixed>  $rows
     * @return list<array{ingredient: Ingredient, quantity: string}>
     */
    private function lines(int $storeId, array $rows): array
    {
        if ($rows === []) {
            throw ValidationException::withMessages(['lines' => 'Kamida bitta masalliq kiriting.']);
        }
        if (count($rows) > self::MAX_LINES) {
            throw ValidationException::withMessages(['lines' => 'Bitta yozuvda ko\'pi bilan ' . self::MAX_LINES . ' ta qator bo\'ladi.']);
        }
        $ids = [];
        foreach ($rows as $row) {
            $ids[] = is_array($row) ? (int) ($row['ingredient_id'] ?? 0) : 0;
        }
        $ingredients = Ingredient::where('store_id', $storeId)->whereIn('id', array_unique($ids))->get()->keyBy('id');

        $lines = [];
        foreach ($rows as $i => $row) {
            $row = is_array($row) ? $row : [];
            $ingredient = StockQuantity::stockable($ingredients->get((int) ($row['ingredient_id'] ?? 0)), "lines.{$i}.ingredient_id", 'hisobdan chiqarilmaydi');
            $lines[] = ['ingredient' => $ingredient, 'quantity' => StockQuantity::line($ingredient, $row, "lines.{$i}", 'hisobdan chiqarilmaydi', false, self::MAX_QUANTITY)];
        }

        return $lines;
    }

    /**
     * The typing guard: where the lines take more of an ingredient than the branch holds, while it holds any, the
     * unit was probably slipped (12 kg for 1.2 kg). A branch that holds nothing or is below zero already (it does not
     * enter its purchases) is not asked: there the figure cannot tell a slip from the truth. Every caller holds
     * stock.manage, which reads balances, so the refusal tells nothing new; it names the lines, not the balance.
     *
     * @param  list<array{ingredient: Ingredient, quantity: string}>  $lines
     */
    private function refuseLarge(int $storeId, int $branchId, array $lines): void
    {
        $taken = [];
        foreach ($lines as $line) {
            $id = (int) $line['ingredient']->id;
            $taken[$id] = ($taken[$id] ?? BigDecimal::zero())->plus($line['quantity']);
        }
        $held = $this->balances->of($storeId, $branchId, array_keys($taken));

        $large = [];
        $names = [];
        foreach ($lines as $i => $line) {
            $id = (int) $line['ingredient']->id;
            $balance = BigDecimal::of($held[$id]['quantity'] ?? '0');
            if ($balance->isPositive() && $taken[$id]->isGreaterThan($balance)) {
                $large[] = $i;
                $names[$id] = (string) $line['ingredient']->name;
            }
        }
        if ($large !== []) {
            throw PosActionException::invalid(
                'large_writeoff',
                implode(', ', $names) . ': ombordagi qoldiqdan ko\'p hisobdan chiqarilmoqda. Miqdor va birlikni tekshiring; to\'g\'ri bo\'lsa, tasdiqlang.',
                ['lines' => $large],
            );
        }
    }

    private static function text(mixed $text): ?string
    {
        $text = is_string($text) ? trim($text) : '';

        return $text === '' ? null : mb_substr($text, 0, 255);
    }
}
