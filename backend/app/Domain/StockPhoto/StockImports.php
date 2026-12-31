<?php

namespace App\Domain\StockPhoto;

use App\Domain\Ai\Picture;
use App\Domain\PhotoImport\ImportedPhoto;
use App\Domain\PhotoImport\PhotoImport;
use App\Domain\PhotoImport\PhotoImports;
use App\Domain\PhotoImport\ReadPhoto;
use App\Domain\Pos\Billing\PosActionException;
use App\Domain\Pos\Stock\StockLedger;
use App\Domain\Pos\Stock\StockReceipts;
use App\Domain\StockPhoto\Printed\LineNumbers;
use App\Domain\StockPhoto\Printed\Sheet;
use App\Enums\MenuImportPhotoStatus;
use App\Enums\MenuImportStatus;
use App\Enums\MenuUnit;
use App\Enums\StockLineMark;
use App\Enums\StockLineOut;
use App\Enums\StockRowUnit;
use App\Jobs\ReadStockPhoto;
use App\Models\Branch;
use App\Models\CashMovement;
use App\Models\Ingredient;
use App\Models\IngredientPrice;
use App\Models\StockImport;
use App\Models\StockImportPhoto;
use App\Models\StockMovement;
use App\Models\StockReceipt;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Idempotency\IdempotencyService;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Ramsey\Uuid\Uuid;

/**
 * An import of a stock receipt from photos of its paper (docs/STOCK_PHOTO.md): what is shown of it, and the checked list into
 * the stock. The life of its photos is PhotoImports'. One import is one paper of one branch; a person has one open import at
 * most.
 *
 * Nothing about a line is stored but what the reader saw: its ingredient, its numbers and its doubts are made anew each time
 * it is shown, from the ingredients and prices of that moment and for the person who looks.
 *
 * @extends PhotoImports<StockImport>
 *
 * @phpstan-import-type Page from Printed\Paper
 * @phpstan-import-type Head from Sheet
 * @phpstan-import-type Remembered from Printed\Goods
 * @phpstan-import-type Said from StoreGoods
 * @phpstan-type Kept array{key: string, ingredient_id: int|null, new: array{name: string, base_unit: MenuUnit}|null, quantity: string, unit: StockRowUnit, amount: string|null, pack_each: string|null, stock_quantity: string|null, pack_confirmed: bool, free: bool}
 * @phpstan-type Goods array{ingredient_id: int|null, quantity: string|null, ...}
 * @phpstan-type Result array{receipt_uuid: string, lines: int, created: int, total: string}
 */
final class StockImports extends PhotoImports
{
    public const PHOTOS_MAX = 4;

    public const LINES_MAX = 100;

    /** How far the quantity on the screen may be from ours: a part of it */
    private const SEEN_ROUNDED = '0.005';

    /** Receipts looked at for one that seems to be of the same paper */
    private const ALIKE_MAX = 50;

    /** What the receipt's idempotency key is made in (UUID v5): one import, one receipt */
    private const RECEIPT_KEYS = '5a0f6f0e-9a52-4d0c-8f5e-3c1c0b7f4e21';

    public function __construct(
        private readonly StockReceipts $receipts,
        private readonly StockLedger $ledger,
        private readonly StoreGoods $goods,
        private readonly AuditLogger $audit,
        IdempotencyService $idempotency,
    ) {
        parent::__construct($idempotency);
    }

    protected static function settings(): string
    {
        return 'stock.photo';
    }

    protected static function folder(): string
    {
        return 'stock-imports';
    }

    protected static function imports(): string
    {
        return StockImport::class;
    }

    protected static function photos(): string
    {
        return StockImportPhoto::class;
    }

    protected static function refused(): string
    {
        return StockImportRefused::class;
    }

    protected function reading(int $photoId, int $storeId): ReadPhoto
    {
        return new ReadStockPhoto($photoId, $storeId);
    }

    /**
     * @param  StockImport  $import
     *
     * @throws ValidationException the same picture is in the import already: its lines would be there twice
     */
    protected function photoRow(PhotoImport $import, Picture $picture, int $n): array
    {
        $hash = hash('sha256', $picture->jpeg);
        if ($import->photos()->where('picture_hash', $hash)->exists()) {
            throw ValidationException::withMessages([$import->wasRecentlyCreated ? 'photos.' . ($n - 1) : 'photo' => 'Bu rasm ikki marta tanlangan. Har sahifani bir marta yuboring.']);
        }

        return ['picture_hash' => $hash];
    }

    // --- Reading an import --------------------------------------------------------------------------------------------

    /** The person's own open import in a branch */
    public function open(Branch $branch, User $user): ?StockImport
    {
        return $this->own($branch, $user)->open()->with('photos')->first();
    }

    /**
     * Whether this person may throw it away: they started it, or whoever did works here no longer.
     */
    public function mayDiscard(StockImport $import, User $user): bool
    {
        return $import->created_by === null || $import->created_by === $user->id
            || !User::query()->whereKey($import->created_by)->where('store_id', $import->store_id)->exists();
    }

    /**
     * @return Builder<StockImport>
     */
    private function own(Branch $branch, User $user): Builder
    {
        return $this->ofStore((int) $branch->store_id)->where('branch_id', $branch->id)->where('created_by', $user->id);
    }

    /**
     * As the API shows it to this person. A closed import shows no lines: they are in the stock, or thrown away.
     *
     * @return array<string, mixed>
     */
    public function present(StockImport $import, Viewer $viewer): array
    {
        $sheet = $this->sheet($import);
        $lines = $import->closed === null ? $this->lines($import, $sheet, $viewer) : [];
        $paper = $sheet->head($import->created_at->toImmutable()->setTimezone('Asia/Tashkent'));
        $total = Sheet::total($lines);

        return [
            'id' => $import->id,
            'status' => $import->status(),
            'branch_id' => $import->branch_id,
            'created_at' => $import->created_at->toIso8601String(),
            'sees_money' => $viewer->seesMoney,
            'photos' => self::presentPhotos($import, fn (ImportedPhoto $photo) => ['lines' => $photo instanceof StockImportPhoto ? count($photo->paper['lines'] ?? []) : 0]),
            'paper' => $paper,
            'total' => $total,
            'same_as' => $import->closed === null ? $this->sameAs($import, $paper, [$paper['total'], $total], self::goods($lines), $viewer) : null,
            'lines' => array_map(fn (array $line) => array_diff_key($line, ['lesson' => true, 'in_base' => true]), $lines),
            'lines_max' => self::LINES_MAX,
            'lines_cut' => $import->closed === null ? $sheet->cut() : 0,
            'result' => $import->result,
        ];
    }

    private function sheet(StockImport $import): Sheet
    {
        $pages = $this->pages($import);
        $names = array_merge(...array_map(fn (array $page) => array_column($page['lines'], 'name'), array_values($pages)));

        return new Sheet($pages, $this->goods->of($import->store_id, $names), $import->photos->pluck('id', 'n')->all());
    }

    /**
     * @return array<int, Page>
     */
    private function pages(StockImport $import): array
    {
        $pages = [];
        foreach ($import->photos as $photo) {
            if ($photo->state() === MenuImportPhotoStatus::DONE && $photo->paper !== null) {
                $pages[$photo->n] = $photo->paper;
            }
        }

        /** @var array<int, Page> $pages */
        return $pages;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function lines(StockImport $import, Sheet $sheet, Viewer $viewer): array
    {
        $ids = $sheet->ingredients();
        if ($ids === []) {
            return $sheet->lines([], [], $viewer->seesMoney);
        }
        $ingredients = Ingredient::query()->where('store_id', $import->store_id)->whereIn('id', $ids)->get();
        $priced = IngredientPrice::query()->where('store_id', $import->store_id)->whereIn('ingredient_id', $ids)->distinct()->pluck('ingredient_id');

        return $sheet->lines(
            $this->receipts->knownPrices($import->branch()->firstOrFail(), array_values($ingredients->all()), $viewer->user, $viewer->seesMoney),
            array_fill_keys($priced->map(fn (mixed $id) => (int) $id)->all(), true),
            $viewer->seesMoney,
        );
    }

    /**
     * The live receipt this very paper seems to have made already: one of the same number and date, or of the very same picture.
     * One of the same number that comes to the same is it too, whatever date was read. When one of the two has no number, a list
     * from the market above all, it may be one that was photographed in the same branch within a day.
     *
     * @param  array{number: string|null, date: string|null, ...}  $paper
     * @param  list<string|null>  $totals  what it comes to: any of them
     * @param  list<Goods>  $goods  what is on it
     * @return array{uuid: string, received_at: string, created_by: string|null}|null
     */
    private function sameAs(StockImport $import, array $paper, array $totals, array $goods, Viewer $viewer): ?array
    {
        $live = fn () => StockReceipt::query()->where('store_id', $import->store_id)->whereNull('voided_at')
            ->when($viewer->branchId !== null, fn ($query) => $query->where('branch_id', $viewer->branchId))->with('author:id,name')->latest('id');
        $applied = fn () => $this->ofStore($import->store_id)->whereKeyNot($import->id)->whereNotNull('stock_receipt_id');
        $totals = array_values(array_filter($totals, fn (?string $total) => $total !== null && BigDecimal::of($total)->isPositive()));

        $receipt = null;
        if ($paper['number'] !== null) {
            $numbered = fn () => $live()->where('document_number', $paper['number']);
            $receipt = $paper['date'] === null ? null : $numbered()->where('document_date', $paper['date'])->first();
            $receipt ??= $this->comingTo($totals, $numbered()->limit(self::ALIKE_MAX)->get())->first();
        }
        $receipt ??= $live()->whereIn('id', $applied()->whereHas('photos', fn ($query) => $query->whereIn('picture_hash', $import->photos->pluck('picture_hash')))->select('stock_receipt_id'))->first();
        if ($receipt === null && $goods !== []) {
            $recent = $live()->where('branch_id', $import->branch_id)->where('received_at', '>=', now()->subDay())->whereIn('id', $applied()->select('stock_receipt_id'))
                ->when($paper['number'] !== null, fn ($query) => $query->whereNull('document_number'))->with('movements')->limit(self::ALIKE_MAX)->get();
            $asMuch = $this->comingTo($totals, $recent->filter(fn (StockReceipt $one) => $one->movements->count() === count($goods)))->modelKeys();
            $receipt = $recent->first(fn (StockReceipt $one) => in_array($one->id, $asMuch, true) || self::mostlyTheSame($goods, $one));
        }

        return $receipt === null ? null : [
            'uuid' => (string) $receipt->uuid,
            'received_at' => $receipt->received_at->toIso8601String(),
            'created_by' => $receipt->author?->name,
        ];
    }

    /**
     * Those that came to one of these totals, as they were booked or as their own paper says at its foot.
     *
     * @param  list<string>  $totals
     * @param  Collection<int, StockReceipt>  $receipts
     * @return Collection<int, StockReceipt>
     */
    private function comingTo(array $totals, Collection $receipts): Collection
    {
        if ($totals === [] || $receipts->isEmpty()) {
            return $receipts->take(0);
        }
        $printed = [];
        foreach (StockImport::query()->whereIn('stock_receipt_id', $receipts->modelKeys())->with('photos')->get() as $import) {
            $printed[(int) $import->stock_receipt_id] = Sheet::printedTotal($this->pages($import));
        }
        $is = fn (?string $total) => $total !== null && array_filter($totals, fn (string $one) => BigDecimal::of($one)->isEqualTo($total)) !== [];

        return $receipts->filter(fn (StockReceipt $receipt) => $is($receipt->total_amount) || $is($printed[$receipt->id] ?? null));
    }

    /**
     * More than half of the lines are in both, the same ingredient and as much of it.
     *
     * @param  list<Goods>  $goods
     */
    private static function mostlyTheSame(array $goods, StockReceipt $receipt): bool
    {
        $booked = $receipt->movements->map(fn (StockMovement $row) => self::line((int) $row->ingredient_id, $row->quantity))->all();
        $most = max(count($goods), count($booked));
        $both = 0;
        foreach ($goods as $one) {
            $at = $one['ingredient_id'] === null || $one['quantity'] === null ? false : array_search(self::line($one['ingredient_id'], $one['quantity']), $booked, true);
            if ($at !== false) {
                unset($booked[$at]);
                $both++;
            }
        }

        return 2 * $both > $most;
    }

    private static function line(int $ingredient, string $quantity): string
    {
        return $ingredient . ':' . BigDecimal::of($quantity)->toScale(3, RoundingMode::HalfUp);
    }

    /**
     * What of the lines as they are shown would go into the stock, each in the ingredient's own unit.
     *
     * @param  array<array<string, mixed>>  $lines
     * @return list<Goods>
     */
    private static function goods(array $lines): array
    {
        return array_values(array_map(fn (array $line) => ['ingredient_id' => $line['ingredient']['id'] ?? null, 'quantity' => $line['in_base']],
            array_filter($lines, fn (array $line) => $line['leave_out'] === null)));
    }

    // --- Photos -------------------------------------------------------------------------------------------------------

    /**
     * A new import; the person's own open one in the branch, if any, is discarded. A colleague's never is.
     *
     * @param  non-empty-list<Picture>  $pictures
     *
     * @throws StockImportRefused
     */
    public function start(Branch $branch, array $pictures, ?CashMovement $expense, User $user, Request $request): StockImport
    {
        return $this->begin((int) $branch->store_id, ['branch_id' => $branch->id, 'cash_movement_id' => $expense?->id, 'created_by' => $user->id],
            $this->own($branch, $user), $pictures, $request);
    }

    /** A branch goes, and what was entered from photos there without coming to a receipt goes with it, pictures too. */
    public static function forget(Branch $branch): void
    {
        $imports = fn () => StockImport::query()->where('store_id', $branch->store_id)->where('branch_id', $branch->id);
        $photos = fn () => StockImportPhoto::query()->whereIn('stock_import_id', $imports()->select('id'));
        self::deleteAfterCommit($photos()->whereNotNull('path')->pluck('path')->all());
        $photos()->delete();
        $imports()->delete();
    }

    // --- Into the stock -----------------------------------------------------------------------------------------------

    /**
     * The lines the person kept become one receipt (StockReceipts::create), the new ingredients are made and the names
     * remembered: all of it or nothing. A second time the first one's result, whatever is sent.
     *
     * @param  Head|array{number: string|null, date: string|null, supplier: string|null}  $paper
     * @param  list<Kept>  $lines
     * @param  list<string>  $seen  the lines whose jump of the price the person has seen
     * @param  string|null  $seenSame  the receipt they were told this paper has made already
     * @return array{receipt_uuid: string, lines: int, created: int, total: string, already: bool}
     *
     * @throws StockImportRefused
     * @throws PosActionException stock_busy
     * @throws ValidationException
     */
    public function apply(StockImport $import, array $paper, array $lines, array $seen, ?string $seenSame, Viewer $viewer): array
    {
        return DB::transaction(function () use ($import, $paper, $lines, $seen, $seenSame, $viewer) {
            $import = $this->lockForApply($import);
            if ($import->closed === MenuImportStatus::APPLIED && $import->result !== null) {
                return $import->result + ['already' => true];
            }

            // The ledger's lock first: whoever receives goods into this store waits here, and finds the names made before
            return $this->ledger->locked($import->store_id, fn () => $this->receive($import, $paper, $lines, $seen, $seenSame, $viewer), StockReceipts::LOCK_WAIT_MS) + ['already' => false];
        });
    }

    /**
     * @param  array{number: string|null, date: string|null, supplier: string|null, ...}  $paper
     * @param  list<Kept>  $lines
     * @param  list<string>  $seen
     * @return Result
     */
    private function receive(StockImport $import, array $paper, array $lines, array $seen, ?string $seenSame, Viewer $viewer): array
    {
        $sheet = $this->sheet($import);
        $printed = $sheet->printed();
        $shown = array_column($this->lines($import, $sheet, $viewer), null, 'key');

        $rows = [];
        $names = [];
        $made = [];
        foreach ($lines as $i => $line) {
            if (!isset($printed[$line['key']])) {
                throw ValidationException::withMessages(["lines.{$i}.key" => "Bu qator rasmda yo'q. Sahifani yangilang."]);
            }
            [$ingredient, $new] = match (true) {
                $line['ingredient_id'] !== null => [$this->goods->existing($import->store_id, $line['ingredient_id'], "lines.{$i}.ingredient_id"), false],
                $line['new'] !== null => $this->goods->named($import->store_id, $line['new']['name'], $line['new']['base_unit'], "lines.{$i}.new.name"),
                default => throw ValidationException::withMessages(["lines.{$i}.ingredient_id" => 'Masalliqni tanlang.']),
            };
            if ($new) {
                $made[] = (string) $ingredient->name;
            }
            $said = $this->said($ingredient, $line, $shown[$line['key']], $sheet->remembered($line['key']), $i);
            $names[] = ['printed' => $printed[$line['key']], 'said' => $said];
            $free = $line['free'] && ($line['amount'] === null || BigDecimal::of($line['amount'])->isZero());
            if (!$free && $line['amount'] === null && $shown[$line['key']]['leave_out'] === StockLineOut::FREE) {
                throw ValidationException::withMessages(["lines.{$i}.amount" => "Qog'ozda narxi 0. Summasini yozing yoki tekinga kelgan bo'lsa, shuni belgilang."]);
            }
            $rows[] = [
                'ingredient_id' => $ingredient->id,
                'quantity' => $this->inBase($ingredient, $line, $said['piece_each'] ?? null, $i),
                'unit' => $ingredient->base_unit?->value,
                'amount' => $free ? null : $line['amount'],
            ];
        }

        // Under the ledger's lock, so one booked a moment ago is seen. The paper as the person has it now: they may have corrected
        // the number that was read
        $head = $sheet->head($import->created_at->toImmutable()->setTimezone('Asia/Tashkent'));
        $same = $this->sameAs($import, $paper['number'] === null ? $head : $paper, [$head['total'], Sheet::total(array_values($shown)), Sheet::total($rows)], $rows, $viewer);
        if ($same !== null && $same['uuid'] !== $seenSame) {
            throw StockImportRefused::samePaper($same);
        }

        $receipt = $this->receipt($import, $rows, $paper, array_column($lines, 'key'), $seen, $viewer);
        $this->goods->remember($import->store_id, $names);

        $result = ['receipt_uuid' => (string) $receipt->uuid, 'lines' => count($rows), 'created' => count($made), 'total' => (string) $receipt->total_amount];
        $this->close($import, MenuImportStatus::APPLIED, $result, ['stock_receipt_id' => $receipt->id]);
        // The new ingredients may be made by somebody who holds no more than stock.manage: said here by name
        $this->audit->record('stock_import.applied', $import, after: array_diff_key($result, ['total' => true]), meta: $made === [] ? [] : ['new_ingredients' => $made]);

        return $result;
    }

    /**
     * What the person says of this printed name: the ingredient, what it is counted in, and how much one sack or bunch holds.
     *
     * @param  Kept  $line
     * @param  array<string, mixed>  $shown  the line as they saw it
     * @param  Remembered|null  $kept
     * @return Said
     */
    private function said(Ingredient $ingredient, array $line, array $shown, ?array $kept, int $i): array
    {
        $said = ['ingredient_id' => $ingredient->id, 'unit' => $line['unit']];
        if ($line['pack_each'] !== null && !BigDecimal::of($line['pack_each'])->isPositive()) {
            throw ValidationException::withMessages(["lines.{$i}.pack_each" => "Bittasida qancha borligi 0 dan katta bo'lsin."]);
        }
        $asShown = ($shown['ingredient']['id'] ?? $ingredient->id) === $ingredient->id && $shown['unit'] === $line['unit'];
        if ($ingredient->base_unit !== null && $line['unit']->base() !== $ingredient->base_unit) {
            // Bunches of something kept in kilograms: without the weight of one there is nothing to receive
            $same = $kept !== null && $kept['ingredient_id'] === $ingredient->id && $kept['piece_unit'] === $line['unit'] ? $kept['piece_each'] : null;
            $each = $line['pack_each'] ?? $same ?? ($asShown ? $shown['pack']['each'] ?? null : null);

            return $said + [
                'piece_each' => $each ?? throw ValidationException::withMessages(["lines.{$i}.pack_each" => "1 {$line['unit']->label()} qancha kelishini yozing."]),
                'piece_unit' => $line['unit'],
            ];
        }
        $each = $shown['lesson'] === null ? null : $this->packSaid($line, $shown, $asShown);

        return $said + ($each === null ? [] : ['pack_each' => $each, 'pack_unit' => $shown['lesson']]);
    }

    /**
     * How much one sack holds, when somebody said so: the paper, this store before, or the person now by typing it, choosing
     * between two sizes or confirming one. What the system made of the last price is no lesson because nobody objected to it.
     *
     * @param  Kept  $line
     * @param  array<string, mixed>  $shown
     */
    private function packSaid(array $line, array $shown, bool $asShown): ?string
    {
        $each = $shown['pack']['each'] ?? null;
        $sent = $line['pack_each'];
        if ($sent !== null && ($line['pack_confirmed'] || $each === null || !BigDecimal::of($sent)->isEqualTo($each))) {
            return $sent;
        }
        if (!$asShown || $each === null) {
            return null;
        }
        $is = fn (?string $quantity) => $quantity !== null && BigDecimal::of($quantity)->isEqualTo($line['quantity']);
        $guessed = in_array(StockLineMark::PACK_FROM_PRICE, $shown['marks'], true);
        if (($guessed || in_array(StockLineMark::PACK_DIFFERS, $shown['marks'], true)) && $is($shown['options'][1]['quantity'] ?? null)) {
            return (string) BigDecimal::of($line['quantity'])->dividedBy($shown['pack']['count'], 6, RoundingMode::HalfUp);
        }

        return $guessed || !$is($shown['quantity']) ? null : $each;
    }

    /**
     * @param  Kept  $line
     */
    private function inBase(Ingredient $ingredient, array $line, ?string $pieceEach, int $i): string
    {
        $quantity = $ingredient->base_unit === null ? BigDecimal::of($line['quantity'])
            : LineNumbers::inBase(BigDecimal::of($line['quantity']), $line['unit'], $ingredient->base_unit, $pieceEach === null ? null : BigDecimal::of($pieceEach));
        if ($quantity === null || !$quantity->isPositive()) {
            throw ValidationException::withMessages(["lines.{$i}.quantity" => 'Qancha kelganini yozing.']);
        }
        // The screen made its own number of the same answers, and the person has agreed to that one
        if ($line['stock_quantity'] !== null && $quantity->minus($line['stock_quantity'])->abs()->isGreaterThan($quantity->multipliedBy(self::SEEN_ROUNDED))) {
            // The panel knows this answer by its sentence (OTHER_QUANTITY, partner/web/src/components/stockphoto/api.ts)
            throw ValidationException::withMessages(["lines.{$i}.quantity" => 'Miqdor ekrandagidan boshqacha chiqdi. Sahifani yangilang.']);
        }

        return (string) $quantity;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  array{number: string|null, date: string|null, supplier: string|null, ...}  $paper
     * @param  list<string>  $keys
     * @param  list<string>  $seen
     *
     * @throws StockImportRefused price_jump
     */
    private function receipt(StockImport $import, array $rows, array $paper, array $keys, array $seen, Viewer $viewer): StockReceipt
    {
        $create = fn (bool $confirm) => $this->receipts->create(
            $import->branch()->firstOrFail(),
            ['cash_movement_uuid' => $import->expense?->uuid, 'confirm' => $confirm, 'lines' => $rows],
            Uuid::uuid5(self::RECEIPT_KEYS, "stock-import:{$import->id}")->toString(),
            $viewer->user,
            $viewer->seesMoney,
            ['document_number' => $paper['number'], 'document_date' => $paper['date'], 'supplier' => $paper['supplier']],
            self::LINES_MAX,
        )['receipt'];

        try {
            return $create(false);
        } catch (PosActionException $e) {
            if ($e->reason !== 'price_jump') {
                throw $e;
            }
        }
        // Refused before anything was written; the lines the person has not seen yet go back to them
        $jumps = array_map(fn (array $jump) => ['key' => $keys[$jump['index']]] + array_diff_key($jump, ['index' => true]), $e->context['lines']);
        $unseen = array_values(array_filter($jumps, fn (array $jump) => !in_array($jump['key'], $seen, true)));

        return $unseen === [] ? $create(true) : throw StockImportRefused::priceJump($unseen);
    }
}
