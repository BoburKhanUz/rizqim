<?php

namespace App\Http\Controllers\Api\V1\Menu;

use App\Domain\Ai\PhotoFile;
use App\Domain\Ai\PhotoRefused;
use App\Domain\Ai\Picture;
use App\Domain\MenuPhoto\MenuImports;
use App\Domain\MenuPhoto\Printed\PrintedPrice;
use App\Enums\MenuImportPhotoFailure;
use App\Enums\MenuImportPhotoStatus;
use App\Enums\MenuImportStatus;
use App\Enums\MenuImportUnit;
use App\Enums\MenuPriceDoubt;
use App\Jobs\ReadMenuPhoto;
use App\Models\MenuImport;
use App\Models\ProductVariant;
use App\Rules\WholeSom;
use App\Services\Auth\PermissionService;
use App\Support\UzValidation;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\Response as ApiDocResponse;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * A restaurant enters its menu from photos (docs/MENU_PHOTO.md): photos in, a list to check, the checked list into the
 * menu. menu.manage, behind App\Domain\MenuPhoto\EnsureMenuPhoto (403 `menu_photo_off`). Another store's import: 404.
 */
#[Group('Owner: menu from photos', "Menyuni rasmdan kiritish (menu.manage; o'chiq bo'lsa 403 menu_photo_off).")]
class MenuImportController extends MenuStaffController
{
    private const ITEM = 'array{key: string, photo: int, box: array{x: float, y: float, w: float, h: float}|null, name: string, heading: string, category_id: int|null, '
        . 'variants: list<array{name: string|null, unit: ' . MenuImportUnit::class . ', price: int|null, reason: ' . MenuPriceDoubt::class . '|null, options: list<int>}>, '
        . 'existing: array{product_id: int, variant_id: int|null, price: int|null}|null}';

    private const RESULT = 'array{created: int, repriced: int}';

    private const IMPORT = 'array{id: int, status: ' . MenuImportStatus::class . ', created_at: string, '
        . 'photos: list<array{n: int, status: ' . MenuImportPhotoStatus::class . ', reason: ' . MenuImportPhotoFailure::class . '|null, dishes: int, width: int, height: int}>, '
        . 'items: list<' . self::ITEM . '>, result: ' . self::RESULT . '|null}';

    private const ONE = 'array{success: true, message: string, data: ' . self::IMPORT . '}';

    private const REFUSED = 'array{success: false, message: string, data: array{reason: string}}';

    /** KB; what the browser sends is far below it. Public as the two below: the API description reads the rules */
    public const PHOTO_KB = 2048;

    public const DISHES_MAX = 300;

    public const VARIANTS_MAX = 10;

    public function __construct(private readonly MenuImports $imports, PermissionService $permissions)
    {
        parent::__construct($permissions);
    }

    /**
     * Start an import
     *
     * multipart/form-data: `photos[]`, 1 to 8 photos of a menu in its order (JPG, PNG or WebP, each at most 2 MB and
     * 2600 px on the long side). Each is read on its own; ask GET /owner/menu-imports/{id} every 2–3 seconds until `status`
     * is not `reading`. The store's open import, if any, is discarded. Send an Idempotency-Key. 429 `menu_photo_limit`: the
     * day's limit is used up; 429 without a reason: ten uploads a minute.
     */
    #[ApiDocResponse(201, type: self::ONE)]
    #[ApiDocResponse(429, type: self::REFUSED, description: 'menu_photo_limit')]
    public function store(Request $request): JsonResponse
    {
        $storeId = $this->storeId($request);
        $request->validate([
            'photos' => 'required|array|min:1|max:' . MenuImports::PHOTOS_MAX,
            'photos.*' => 'required|file|max:' . self::PHOTO_KB,
        ], self::photoMessages('photos.*') + UzValidation::messages(['photos.required' => 'Menyu rasmini tanlang.', 'photos.max' => 'Ko\'pi bilan :max ta rasm yuklash mumkin.']), ['photos' => 'Rasmlar', 'photos.*' => 'Rasm']);

        $this->imports->mayStart($storeId);

        $pictures = [];
        foreach (array_values((array) $request->file('photos')) as $i => $file) {
            $pictures[] = self::picture($file, "photos.{$i}");
        }
        if ($pictures === []) {
            throw ValidationException::withMessages(['photos' => 'Menyu rasmini tanlang.']);
        }

        return $this->success($this->imports->present($this->imports->start($storeId, $pictures, $request)), '', 201);
    }

    /**
     * The open import
     *
     * The one that is being read, waits to be checked or has failed; `data: null` when there is none.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . self::IMPORT . '|null}')]
    public function open(Request $request): JsonResponse
    {
        $import = $this->imports->open($this->storeId($request));

        return self::fresh($this->success($import === null ? null : $this->imports->present($import)));
    }

    /**
     * An import
     *
     * `items`: the dishes of the photos read so far (`photos[].status` = `done`), in the order of the paper; empty once the
     * import is applied or discarded. `box`: where the dish's line is on its photo, as parts of its width and height
     * (approximate; null: not known). `price` null with a `reason` waits for a person: `unreadable` (`options`: empty,
     * or the one number that was read and is hardly this price, such as a bare 2024); `corrected` by hand or two prices for one thing
     * (`options`: what was seen, the newest first; then their other readings, 800 000 for 800); `zeros`, too many or too few of them
     * (`options`: the likely one, the one read; or the printed 800, then 800 000). `existing`: the menu has a dish of this name; `variant_id` and `price` only when one variant stands against
     * one. `photos[].reason`: `unreadable` (no menu can be read on it) or `unavailable` (nobody could read it).
     */
    #[ApiDocResponse(200, type: self::ONE)]
    public function show(Request $request, int $id): JsonResponse
    {
        return self::fresh($this->success($this->imports->present($this->import($request, $id))));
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
        $jpeg = $path === null ? null : MenuImports::disk()->get($path);
        if ($jpeg === null) {
            return $this->error('Rasm topilmadi.', [], 404);
        }

        // A photo taken again has the same address: the browser asks anew, and gets 304 for the one it has
        $response = response($jpeg, 200, ['Content-Type' => 'image/jpeg', 'Content-Disposition' => 'inline', 'X-Content-Type-Options' => 'nosniff']);
        $response->setEtag(md5($path))->setCache(['private' => true, 'no_cache' => true]);
        $response->isNotModified($request);

        return $response;
    }

    /**
     * Take a photo again
     *
     * multipart/form-data: `photo`, as in POST /owner/menu-imports. Takes the place of photo `n` with its dishes, and is
     * read anew. 409 `menu_import_closed`: applied or discarded. 429 `menu_photo_limit`: the import has asked for 16
     * readings; 429 without a reason: ten uploads a minute.
     */
    #[ApiDocResponse(200, type: self::ONE)]
    #[ApiDocResponse(409, type: self::REFUSED, description: 'menu_import_closed')]
    #[ApiDocResponse(429, type: self::REFUSED, description: 'menu_photo_limit')]
    public function replacePhoto(Request $request, int $id, int $n): JsonResponse
    {
        $import = $this->import($request, $id);
        $request->validate(['photo' => 'required|file|max:' . self::PHOTO_KB], self::photoMessages('photo') + UzValidation::messages(['photo.required' => 'Menyu rasmini tanlang.']), ['photo' => 'Rasm']);
        $this->imports->mayReplace($import, $n);
        $picture = self::picture($request->file('photo'), 'photo');

        return $this->success($this->imports->present($this->imports->replacePhoto($import, $n, $picture)));
    }

    /**
     * Leave a photo out
     *
     * Its dishes go too. 409 `menu_import_last_photo`: an import has at least one photo; `menu_import_closed`: applied or
     * discarded.
     */
    #[ApiDocResponse(200, type: self::ONE)]
    #[ApiDocResponse(409, type: self::REFUSED, description: 'menu_import_last_photo, menu_import_closed')]
    public function removePhoto(Request $request, int $id, int $n): JsonResponse
    {
        return $this->success($this->imports->present($this->imports->removePhoto($this->import($request, $id), $n)));
    }

    /**
     * Put the checked list into the menu
     *
     * `items`: the dishes to add (at most 300, each `key` once), as the person left them; they become active products
     * without a picture and without a stock count. A variant's `name` may be null when it is the only one. `prices`: new
     * prices of variants the menu has; `was`: the price the person saw. One of the two lists may be empty. All or nothing.
     * Asked again, answers the first result and changes nothing; `already`: the import had been applied before this request
     * came, by an earlier one of this person or by somebody else. 409 `price_changed`: a price is no longer `was`
     * (`data.prices`: what they are now); `menu_import_reading`: a photo is still being read; `menu_import_closed`: the
     * import was discarded.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: array{created: int, repriced: int, already: bool}}')]
    #[ApiDocResponse(409, type: 'array{success: false, message: string, data: array{reason: string, prices?: list<array{variant_id: int, price: int}>}}', description: 'price_changed, menu_import_reading, menu_import_closed')]
    public function apply(Request $request, int $id): JsonResponse
    {
        $import = $this->import($request, $id);
        // The first answer again before the body is looked at: by now its prices are the old ones
        if ($import->closed === MenuImportStatus::APPLIED && $import->result !== null) {
            return $this->success($import->result + ['already' => true], "Menyuga qo'shilgan.");
        }

        $data = $request->validate([
            'items' => 'present|array|max:' . self::DISHES_MAX,
            'items.*.key' => 'required|string|max:16|distinct:strict',
            'items.*.name' => 'required|string|max:255',
            'items.*.category_id' => 'required|integer|min:1|max:999999999999999999',
            'items.*.variants' => 'required|array|min:1|max:' . self::VARIANTS_MAX,
            'items.*.variants.*.name' => 'nullable|string|max:255',
            'items.*.variants.*.unit' => ['required', 'string', Rule::in([MenuImportUnit::PIECE->value, MenuImportUnit::KG->value])],
            'items.*.variants.*.price' => ['required', 'numeric', 'min:1', 'max:' . PrintedPrice::MAX, new WholeSom()],
            'prices' => 'present|array|max:' . self::DISHES_MAX,
            'prices.*.variant_id' => 'required|integer|min:1|max:999999999999999999|distinct',
            'prices.*.price' => ['required', 'numeric', 'min:1', 'max:' . PrintedPrice::MAX, new WholeSom()],
            'prices.*.was' => 'required|integer|min:0|max:9999999999',
        ], UzValidation::messages([
            'items.*.key.distinct' => 'Bu taom ro\'yxatda ikki marta yuborilgan.',
            'items.*.category_id.required' => 'Kategoriyani tanlang.',
            'items.*.name.required' => 'Taom nomini yozing.',
            'items.*.variants.*.price.required' => 'Narxni yozing.',
            'prices.*.price.required' => 'Narxni yozing.',
            'prices.*.variant_id.distinct' => 'Bitta taomning narxi ikki marta yuborilgan.',
        ]), [
            'items' => 'Taomlar', 'items.*.key' => 'Taom', 'items.*.name' => 'Nomi', 'items.*.category_id' => 'Kategoriya', 'items.*.variants' => 'Turlari',
            'items.*.variants.*.name' => 'Tur nomi', 'items.*.variants.*.unit' => 'O\'lchov birligi', 'items.*.variants.*.price' => 'Narx',
            'prices' => 'Narxlar', 'prices.*.variant_id' => 'Taom', 'prices.*.price' => 'Narx', 'prices.*.was' => 'Oldingi narx',
        ]);
        $this->checkAgainstMenu($import, $data);

        $dishes = array_map(fn (array $item) => [
            'key' => (string) $item['key'],
            'name' => trim($item['name']),
            'category_id' => (int) $item['category_id'],
            'variants' => array_map(fn (array $variant) => [
                'name' => filled($variant['name'] ?? null) ? trim($variant['name']) : null,
                'unit' => (string) $variant['unit'],
                'price' => (int) $variant['price'],
            ], array_values($item['variants'])),
        ], array_values($data['items']));
        $prices = array_map(fn (array $row) => ['variant_id' => (int) $row['variant_id'], 'price' => (int) $row['price'], 'was' => (int) $row['was']], array_values($data['prices']));

        return $this->success($this->imports->apply($import, $dishes, $prices), "Menyuga qo'shildi.");
    }

    /**
     * Throw an import away
     *
     * Its pictures are deleted at once. 409 `menu_import_closed`: it is applied already.
     */
    #[ApiDocResponse(200, type: self::ONE)]
    #[ApiDocResponse(409, type: self::REFUSED, description: 'menu_import_closed')]
    public function destroy(Request $request, int $id): JsonResponse
    {
        return $this->success($this->imports->present($this->imports->discard($this->import($request, $id))));
    }

    // --- Shared -------------------------------------------------------------------------------------------------------

    private function import(Request $request, int $id): MenuImport
    {
        $import = $this->imports->find($this->storeId($request), $id);
        if ($import === null) {
            throw new HttpResponseException($this->error("Ro'yxat topilmadi.", [], 404));
        }

        return $import;
    }

    private static function fresh(JsonResponse $response): JsonResponse
    {
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }

    private static function picture(mixed $file, string $field): Picture
    {
        try {
            return PhotoFile::clean($file instanceof UploadedFile ? $file->getContent() : '');
        } catch (PhotoRefused $e) {
            throw ValidationException::withMessages([$field => $e->getMessage()]);
        }
    }

    /**
     * @return array<string, string>
     */
    private static function photoMessages(string $field): array
    {
        return [
            "{$field}.max" => 'Rasm ' . intdiv(self::PHOTO_KB, 1024) . ' MB dan katta bo\'lmasin.',
            "{$field}.file" => 'Rasm yuklanmadi. Qayta urinib ko\'ring.',
            "{$field}.uploaded" => 'Rasm yuklanmadi. Qayta urinib ko\'ring.',
        ];
    }

    /**
     * What the rules cannot say: the keys are this import's, the categories can hold a dish, two variants need names, the
     * priced variants are the store's.
     *
     * @param  array<string, mixed>  $data  validated
     */
    private function checkAgainstMenu(MenuImport $import, array $data): void
    {
        $errors = [];
        if ($data['items'] === [] && $data['prices'] === []) {
            $errors['items'] = 'Kamida bitta taom qoldiring.';
        }
        $keys = $data['items'] === [] ? [] : $this->imports->keys($import);
        $categories = $data['items'] === [] ? [] : ReadMenuPhoto::categories();
        foreach ($data['items'] as $i => $item) {
            if (!isset($keys[$item['key']])) {
                $errors["items.{$i}.key"] = "Bu taom ro'yxatda yo'q. Sahifani yangilang.";
            }
            if (!isset($categories[(int) $item['category_id']])) {
                $errors["items.{$i}.category_id"] = 'Kategoriyani tanlang.';
            }
            foreach (count($item['variants']) > 1 ? $item['variants'] : [] as $v => $variant) {
                if (blank($variant['name'] ?? null)) {
                    $errors["items.{$i}.variants.{$v}.name"] = 'Tur nomini yozing (masalan yarim).';
                }
            }
        }
        $ids = array_map(fn (array $row) => (int) $row['variant_id'], $data['prices']);
        $own = $ids === [] ? [] : ProductVariant::query()->whereIn('id', $ids)->whereRelation('product', 'store_id', $import->store_id)->pluck('id')->map(fn ($id) => (int) $id)->all();
        foreach ($ids as $i => $id) {
            if (!in_array($id, $own, true)) {
                $errors["prices.{$i}.variant_id"] = "Bu taom menyuda yo'q. Sahifani yangilang.";
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }
}
