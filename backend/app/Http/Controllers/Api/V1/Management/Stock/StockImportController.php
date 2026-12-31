<?php

namespace App\Http\Controllers\Api\V1\Management\Stock;

use App\Domain\Pos\Stock\PurchaseExpenses;
use App\Domain\Pos\Stock\StockView;
use App\Domain\StockPhoto\Printed\PaperDate;
use App\Domain\StockPhoto\StockImportRefused;
use App\Domain\StockPhoto\StockImports;
use App\Domain\StockPhoto\Viewer;
use App\Enums\MenuImportPhotoFailure;
use App\Enums\MenuImportPhotoStatus;
use App\Enums\MenuImportStatus;
use App\Enums\MenuUnit;
use App\Enums\Permission;
use App\Enums\StockLineAsk;
use App\Enums\StockLineMark;
use App\Enums\StockLineOut;
use App\Enums\StockPackUnit;
use App\Enums\StockRowUnit;
use App\Http\Controllers\Concerns\TakesPhotos;
use App\Models\CashMovement;
use App\Models\StockImport;
use App\Services\Auth\PermissionService;
use App\Support\UzValidation;
use Carbon\CarbonImmutable;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\QueryParameter;
use Dedoc\Scramble\Attributes\Response as ApiDocResponse;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * A stock receipt from a photo of its paper, an invoice or a list from the market (docs/STOCK_PHOTO.md): photos in, one list
 * to look at, the list into the stock. stock.manage, behind App\Domain\StockPhoto\EnsureStockPhoto (403 `stock_photo_off`).
 * Another store's import, another branch's for a caller bound to one, or somebody else's for a caller without a cost
 * permission: 404.
 */
#[Group('Owner: stock', "Ombor daftari: qoldiq, harakatlar, kirim (A2).")]
class StockImportController extends StockController
{
    use TakesPhotos;

    private const LINE = 'array{key: string, photo: int, box: array{x: float, y: float, w: float, h: float}|null, printed: string, printed_pack: string|null, '
        . 'ingredient: array{id: int, name: string}|null, new: array{name: string, base_unit: ' . MenuUnit::class . ', unit: ' . StockRowUnit::class . '}|null, '
        . 'quantity: string|null, unit: ' . StockRowUnit::class . ', unit_label: string, units: list<array{unit: ' . StockRowUnit::class . ', label: string, each: string|null}>, '
        . 'amount: string|null, unit_price: string|null, last_price: string|null, marks: list<' . StockLineMark::class . '>, '
        . 'options: list<array{quantity: string|null, amount: string|null}>, ask: ' . StockLineAsk::class . '|null, '
        . 'pack: array{count: string, unit: ' . StockPackUnit::class . ', label: string, each: string|null}|null, leave_out: ' . StockLineOut::class . '|null}';

    private const RESULT = 'array{receipt_uuid: string, lines: int, created: int, total: string}';

    private const APPLIED = 'array{receipt_uuid: string, lines: int, created: int, total: string, already: bool}';

    private const IMPORT = 'array{id: int, status: ' . MenuImportStatus::class . ', branch_id: int, created_at: string, sees_money: bool, '
        . 'photos: list<array{n: int, status: ' . MenuImportPhotoStatus::class . ', reason: ' . MenuImportPhotoFailure::class . '|null, lines: int, width: int, height: int}>, '
        . 'paper: array{number: string|null, date: string|null, supplier: string|null, total: string|null}, total: string, '
        . 'same_as: array{uuid: string, received_at: string, created_by: string|null}|null, '
        . 'lines: list<' . self::LINE . '>, lines_max: int, lines_cut: int, result: ' . self::RESULT . '|null}';

    private const ONE = 'array{success: true, message: string, data: ' . self::IMPORT . '}';

    private const REFUSED = 'array{success: false, message: string, data: array{reason: string}}';

    /** KB; what the browser sends is far below it. Public, as all the rules use: the API description reads them */
    public const PHOTO_KB = 2048;

    public const LINES_MAX = StockImports::LINES_MAX;

    public const KEY_MAX = 32;

    public const DECIMAL = 'regex:/^\d{1,9}(\.\d{1,6})?$/';

    public function __construct(private readonly StockImports $imports, private readonly StockView $view, PermissionService $permissions)
    {
        parent::__construct($permissions);
    }

    /**
     * Start an import
     *
     * multipart/form-data: `photos[]`, 1 to 4 photos of ONE paper in the order of its pages (JPG, PNG or WebP, each at most
     * 2 MB and 2600 px on the long side), `branch_id` (a branch-bound caller: their own), `cash_movement_uuid` (optional: the
     * branch's bozorlik expense the goods were bought with). Each photo is read on its own; ask GET /owner/stock/imports/{id}
     * every 2–3 seconds until `status` is not `reading`. The caller's own open import in the branch, if any, is discarded;
     * a colleague's stays as it is. 422 `photos.N`: the same picture twice. 403 `subscription_locked`: the store's subscription
     * is unpaid (receipts by hand stay open). Send an Idempotency-Key. 429 `stock_photo_limit`: the day's limit of the store is
     * used up; 429 without a reason: ten uploads a minute.
     */
    #[ApiDocResponse(201, type: self::ONE)]
    #[ApiDocResponse(429, type: self::REFUSED, description: 'stock_photo_limit')]
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'photos' => 'required|array|min:1|max:' . StockImports::PHOTOS_MAX,
            'photos.*' => 'required|file|max:' . self::PHOTO_KB,
            'branch_id' => 'nullable|integer|min:1',
            'cash_movement_uuid' => 'nullable|uuid',
        ], self::photoMessages('photos.*', self::PHOTO_KB) + UzValidation::messages(['photos.required' => 'Qog\'oz rasmini tanlang.', 'photos.max' => 'Ko\'pi bilan :max ta rasm yuklash mumkin.']), ['photos' => 'Rasmlar', 'photos.*' => 'Rasm']);
        $branch = $this->branch($request, Permission::STOCK_MANAGE);
        $expense = null;
        if (isset($data['cash_movement_uuid'])) {
            $expense = app(PurchaseExpenses::class)->find((int) $branch->store_id, (int) $branch->id, (string) $data['cash_movement_uuid']);
            if (!$expense instanceof CashMovement) {
                throw ValidationException::withMessages(['cash_movement_uuid' => 'Bozorlik chiqimi bu filialda topilmadi.']);
            }
        }
        $this->imports->mayStart((int) $branch->store_id);
        $pictures = self::pictures($request, 'Qog\'oz rasmini tanlang.');

        return $this->shown($request, $this->imports->start($branch, $pictures, $expense, $this->actor($request), $request), 201);
    }

    /**
     * The caller's open import in a branch
     *
     * The one they started that is being read, waits to be looked at or has failed; `data: null` when there is none. A
     * colleague's is never answered here.
     */
    #[QueryParameter('branch_id', description: 'The branch (a branch-bound caller: their own).', type: 'int', required: false)]
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . self::IMPORT . '|null}')]
    public function open(Request $request): JsonResponse
    {
        $request->validate(['branch_id' => 'nullable|integer|min:1']);
        $import = $this->imports->open($this->branch($request, Permission::STOCK_MANAGE), $this->actor($request));

        return $import === null ? self::fresh($this->success(null)) : $this->shown($request, $import);
    }

    /**
     * An import
     *
     * `lines`: what stands on the photos read so far, in the order of the paper; empty once the import is applied or discarded.
     * `lines_cut`: how many lines more the photos have than were taken (a photo gives 100 at most); one receipt takes
     * `lines_max`. `key`: the line's name, new when its photo is taken again.
     * `box`: where the line is on its photo, as parts of its width and height (approximate; null: not known). `printed`: the
     * name as printed; `printed_pack`: "2 × 25 кг", how the quantity was made up. Exactly one of `ingredient` (the store's) and
     * `new` (it adds itself when the import is applied) is there.
     *
     * `quantity` is in `unit` (`unit_label` for people); `units`: what may be chosen instead, the row's own first. `each`: "1"
     * when the ingredient is kept in that very unit; else how many kilograms (litres) are in ONE piece or bunch, null when
     * nobody knows. `amount`: what was paid for the line. `unit_price`, `last_price`: so'm for one `unit`; `last_price` only
     * with `sees_money`.
     *
     * `marks` (or `ask`) not empty: a yellow row, something was worked out or guessed; `options`: the other likely readings,
     * the one taken first. `ask`: the one thing nobody could work out, `quantity`, or `pack`: how many base units one
     * `pack.unit` holds (`pack.each` null; `pack.count` of them came). `leave_out` not null: left out until the person says
     * otherwise, because the goods went back (`return`), never came (`nothing`), or cost nothing (`free`). `total`: the sum of
     * the lines. `same_as`: a live receipt that seems to be of this very paper: the same number and date, the very
     * same picture, or, for a paper without a number, one photographed in the branch within 24 hours with the same total and as
     * many lines, or mostly the same lines.
     */
    #[ApiDocResponse(200, type: self::ONE)]
    public function show(Request $request, int $id): JsonResponse
    {
        return $this->shown($request, $this->import($request, $id));
    }

    /**
     * A photo of an import
     *
     * The picture itself (image/jpeg), as the reader got it. 404 once it is deleted: when the import is discarded, or 30
     * days after it was made.
     */
    #[ApiDocResponse(200, type: 'string', format: 'binary', mediaType: 'image/jpeg', description: 'The picture')]
    public function photo(Request $request, int $id, int $n): Response
    {
        $path = $this->imports->photo($this->import($request, $id), $n)->path;
        $jpeg = $path === null ? null : StockImports::disk()->get($path);
        if ($path === null || $jpeg === null) {
            return $this->error('Rasm topilmadi.', [], 404);
        }

        return self::photoResponse($request, $jpeg, $path);
    }

    /**
     * Take a photo again
     *
     * multipart/form-data: `photo`, as in POST /owner/stock/imports. Takes the place of photo `n` with its lines, and is read
     * anew. 409 `stock_import_closed`: applied or discarded. 429 `stock_photo_limit`: the import has asked for 12 readings;
     * 429 without a reason: ten uploads a minute.
     */
    #[ApiDocResponse(200, type: self::ONE)]
    #[ApiDocResponse(409, type: self::REFUSED, description: 'stock_import_closed')]
    #[ApiDocResponse(429, type: self::REFUSED, description: 'stock_photo_limit')]
    public function replacePhoto(Request $request, int $id, int $n): JsonResponse
    {
        $import = $this->import($request, $id);
        $request->validate(['photo' => 'required|file|max:' . self::PHOTO_KB], self::photoMessages('photo', self::PHOTO_KB) + UzValidation::messages(['photo.required' => 'Qog\'oz rasmini tanlang.']), ['photo' => 'Rasm']);
        $this->imports->mayReplace($import, $n);
        $picture = self::picture($request->file('photo'), 'photo');

        return $this->shown($request, $this->imports->replacePhoto($import, $n, $picture));
    }

    /**
     * Leave a photo out
     *
     * Its lines go too. 409 `stock_import_last_photo`: an import has at least one photo; `stock_import_closed`: applied or
     * discarded.
     */
    #[ApiDocResponse(200, type: self::ONE)]
    #[ApiDocResponse(409, type: self::REFUSED, description: 'stock_import_last_photo, stock_import_closed')]
    public function removePhoto(Request $request, int $id, int $n): JsonResponse
    {
        return $this->shown($request, $this->imports->removePhoto($this->import($request, $id), $n));
    }

    /**
     * Omborga kirim qilish: the list into the stock
     *
     * `lines` (1–100): the lines the person kept, each `key` once, with the ingredient (`ingredient_id`, or `new`: name and
     * unit alone, created now with a record in the audit log), `quantity` in `unit`, `amount` (what was paid; may be left out)
     * and `pack_each`: how many base units one sack or box held (remembered for this printed name), or, for a `unit` the
     * ingredient is not kept in, how many kilograms (litres) one piece or bunch weighs (needed then unless remembered). A size
     * worked out from the last price (`pack_from_price`) is remembered only when the person says it: another `pack_each`, the
     * other of the two `options`, or `pack_confirmed` true. `free` true with no `amount` (or "0"): it came for nothing; a line
     * whose `leave_out` is `free` needs one or the other.
     * `stock_quantity` (optional): what the person saw would go into the stock, in the unit the ingredient is KEPT in (kg, l or
     * pieces; for `new` its `base_unit`), whatever `unit` is. When ours is more than 0.5 % away from it: 422 `lines.N.quantity`,
     * and nothing is booked.
     * `paper`: the number, date (tomorrow at the latest, 400 days ago at the earliest) and supplier to keep with the receipt.
     * 422 `lines.N.key`: the photo was taken again meanwhile, load the import anew.
     *
     * One receipt, as POST /owner/stock/receipts makes it: all or nothing. Asked again, or by somebody else meanwhile, answers
     * the first result with `already` true and changes nothing.
     *
     * 409 `same_paper`: this paper is in the stock already, booked by a colleague meanwhile perhaps; `data.same_as` as in the
     * import. To go on all the same, send its `uuid` as `seen_same_as` (also when the import itself showed `same_as`).
     *
     * 409 `price_jump`: a unit price more than 3 times, or less than a third of, the known one, on a line whose key is not in
     * `seen_jumps` (`data.lines[]`: `key`, `ingredient_id`, `name`, and with a cost permission `current_price`, `new_price`);
     * `stock_import_reading`: a photo is still being read; `stock_import_closed`: the import was discarded; `stock_busy`: the
     * ledger is busy, try again.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . self::APPLIED . '}')]
    #[ApiDocResponse(409, type: 'array{success: false, message: string, data: array{reason: string, lines?: list<array{key: string, ingredient_id: int|null, name: string, current_price?: string, new_price?: string}>, same_as?: array{uuid: string, received_at: string, created_by: string|null}}}', description: 'same_paper, price_jump, stock_import_reading, stock_import_closed, stock_busy')]
    public function apply(Request $request, int $id): JsonResponse
    {
        $import = $this->import($request, $id);
        // The first answer again before the body is looked at
        if ($import->closed === MenuImportStatus::APPLIED && $import->result !== null) {
            return $this->success($import->result + ['already' => true], 'Bu kirim avval saqlangan.');
        }

        $data = $request->validate([
            'paper' => 'nullable|array',
            'paper.number' => 'nullable|string|max:64',
            'paper.date' => 'nullable|date_format:Y-m-d',
            'paper.supplier' => 'nullable|string|max:255',
            'lines' => 'required|array|min:1|max:' . self::LINES_MAX,
            'lines.*.key' => 'required|string|max:' . self::KEY_MAX . '|distinct:strict',
            'lines.*.ingredient_id' => 'nullable|integer|min:1|max:999999999999999999',
            'lines.*.new' => 'nullable|array',
            'lines.*.new.name' => 'required_with:lines.*.new|string|max:120',
            'lines.*.new.base_unit' => ['required_with:lines.*.new', 'string', Rule::enum(MenuUnit::class)],
            'lines.*.new.unit' => ['nullable', 'string', Rule::enum(StockRowUnit::class)],
            'lines.*.quantity' => ['required', 'string', self::DECIMAL],
            'lines.*.unit' => ['required', 'string', Rule::enum(StockRowUnit::class)],
            'lines.*.amount' => ['nullable', 'string', 'regex:/^\d{1,12}(\.\d{1,2})?$/'],
            'lines.*.pack_each' => ['nullable', 'string', self::DECIMAL],
            'lines.*.stock_quantity' => ['nullable', 'string', self::DECIMAL],
            'lines.*.pack_confirmed' => 'nullable|boolean',
            'lines.*.free' => 'nullable|boolean',
            'seen_jumps' => 'nullable|array|max:' . self::LINES_MAX,
            'seen_jumps.*' => 'string|max:' . self::KEY_MAX,
            'seen_same_as' => 'nullable|uuid',
        ], UzValidation::messages([
            'lines.required' => 'Kamida bitta masalliq qoldiring.',
            'lines.max' => "Bitta kirimda ko'pi bilan :max ta qator bo'ladi.",
            'lines.*.key.distinct' => "Bu qator ikki marta yuborilgan. Sahifani yangilang.",
            'lines.*.quantity.required' => 'Qancha kelganini yozing.',
            'lines.*.quantity.regex' => "Miqdor 0 dan katta son bo'lsin (ko'pi bilan 6 xona kasr).",
            'lines.*.pack_each.regex' => "Bittasida qancha borligi 0 dan katta son bo'lsin (ko'pi bilan 6 xona kasr).",
            'lines.*.stock_quantity.regex' => "Miqdor son bo'lsin (ko'pi bilan 6 xona kasr).",
            'lines.*.amount.regex' => "Summa so'mda, 0 dan katta son bo'lsin (ko'pi bilan 2 xona kasr).",
            'lines.*.new.name.required_with' => 'Masalliq nomini yozing.',
        ]), [
            'paper.number' => 'Hujjat raqami', 'paper.date' => 'Hujjat sanasi', 'paper.supplier' => 'Kimdan olingani',
            'lines' => 'Masalliqlar', 'lines.*.key' => 'Qator', 'lines.*.ingredient_id' => 'Masalliq', 'lines.*.new' => 'Yangi masalliq',
            'lines.*.new.name' => 'Masalliq nomi', 'lines.*.new.base_unit' => "O'lchov birligi", 'lines.*.new.unit' => "O'lchov birligi",
            'lines.*.quantity' => 'Miqdor', 'lines.*.unit' => "O'lchov birligi", 'lines.*.amount' => 'Summa', 'lines.*.pack_each' => 'Bittasida qancha', 'lines.*.pack_confirmed' => 'Bittasida qancha',
            'lines.*.free' => 'Tekin', 'lines.*.stock_quantity' => 'Miqdor',
        ]);

        $lines = array_map(fn (array $line) => [
            'key' => (string) $line['key'],
            'ingredient_id' => isset($line['ingredient_id']) ? (int) $line['ingredient_id'] : null,
            'new' => isset($line['new']) ? ['name' => trim((string) $line['new']['name']), 'base_unit' => MenuUnit::from((string) $line['new']['base_unit'])] : null,
            'quantity' => (string) $line['quantity'],
            'unit' => StockRowUnit::from((string) $line['unit']),
            'amount' => isset($line['amount']) && $line['amount'] !== '' ? (string) $line['amount'] : null,
            'pack_each' => isset($line['pack_each']) && $line['pack_each'] !== '' ? (string) $line['pack_each'] : null,
            'stock_quantity' => isset($line['stock_quantity']) && $line['stock_quantity'] !== '' ? (string) $line['stock_quantity'] : null,
            'pack_confirmed' => (bool) ($line['pack_confirmed'] ?? false),
            'free' => (bool) ($line['free'] ?? false),
        ], array_values($data['lines']));
        if (isset($data['paper']['date']) && !PaperDate::isPossible((string) $data['paper']['date'], CarbonImmutable::now('Asia/Tashkent'))) {
            throw ValidationException::withMessages(['paper.date' => "Hujjat sanasi oxirgi 400 kun ichida bo'lsin."]);
        }
        $paper = fn (string $field): ?string => filled($data['paper'][$field] ?? null) ? trim((string) $data['paper'][$field]) : null;

        $result = $this->imports->apply($import, ['number' => $paper('number'), 'date' => $paper('date'), 'supplier' => $paper('supplier')],
            $lines, array_values(array_map(strval(...), $data['seen_jumps'] ?? [])), isset($data['seen_same_as']) ? strtolower((string) $data['seen_same_as']) : null, $this->viewer($request));

        return $this->success($result, $result['already'] ? 'Bu kirim avval saqlangan.' : 'Omborga kirim qilindi.');
    }

    /**
     * Throw an import away
     *
     * Its pictures are deleted at once. 409 `stock_import_closed`: it is applied already. 403 `stock_import_not_yours`: a
     * colleague started it, and only they throw it away while they work here.
     */
    #[ApiDocResponse(200, type: self::ONE)]
    #[ApiDocResponse(403, type: self::REFUSED, description: 'stock_import_not_yours')]
    #[ApiDocResponse(409, type: self::REFUSED, description: 'stock_import_closed')]
    public function destroy(Request $request, int $id): JsonResponse
    {
        $import = $this->import($request, $id);
        if (!$this->imports->mayDiscard($import, $this->actor($request))) {
            throw StockImportRefused::notYours();
        }

        return $this->shown($request, $this->imports->discard($import));
    }

    // --- Shared -------------------------------------------------------------------------------------------------------

    private function import(Request $request, int $id): StockImport
    {
        $import = $this->imports->find($this->storeId($request), $id);
        // Another branch's for a caller bound to one, a colleague's for one who may not see costs: as if it were not there
        if ($import === null || !$this->permissions->allows($request->user(), Permission::STOCK_MANAGE, $import) || !$this->viewer($request)->sees($import)) {
            throw new HttpResponseException($this->error("Ro'yxat topilmadi.", [], 404));
        }

        return $import;
    }

    private function shown(Request $request, StockImport $import, int $status = 200): JsonResponse
    {
        return self::fresh($this->success($this->imports->present($import, $this->viewer($request)), '', $status));
    }

    private function viewer(Request $request): Viewer
    {
        $user = $this->actor($request);

        return new Viewer($user, $this->view->seesMoney($user), $this->permissions->actingBranchId($user));
    }
}
