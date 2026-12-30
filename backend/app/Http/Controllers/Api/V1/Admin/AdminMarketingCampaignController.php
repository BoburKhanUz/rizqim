<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Analytics\Attribution\AttributionRecorder;
use App\Domain\Analytics\StartParam;
use App\Enums\CampaignChannel;
use App\Enums\CampaignLinkTarget;
use App\Enums\CampaignStatusFilter;
use App\Enums\QrFormat;
use App\Http\Requests\Admin\AdminRules;
use App\Models\Campaign;
use App\Services\Admin\AdminAudit;
use App\Services\Admin\Marketing\CampaignLinks;
use App\Services\Admin\Marketing\CampaignQr;
use App\Services\Admin\Marketing\Campaigns;
use App\Services\Admin\Marketing\MarketingException;
use App\Support\RowId;
use App\Support\UzValidation;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\Response as ApiDocResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/**
 * T3 step 4: Marketing -> Kampaniyalar (docs/API.md "Marketing"). Read: admin.marketing.view; change:
 * admin.marketing.manage and a `reason`. A campaign is never deleted (there is no DELETE): it is switched off. Its
 * `code` and `store_id` cannot change. Counts only: no customer is named anywhere. An id beyond the column (a 4-byte
 * integer) is a 404 like any other unknown id (Campaigns::find).
 */
#[Group('Admin')]
class AdminMarketingCampaignController extends AdminMarketingController
{
    private const ROW = 'array{id: int, uuid: string, code: string, name: string, channel: CampaignChannel, channel_label: string, store: array{id: int, name: string}|null, starts_at: string|null, ends_at: string|null, is_active: bool, status: string, status_label: string, cost: string|null, notes: string|null, links: array{miniapp: string|null, bot: string|null, landing: string}, signups: int, created_at: string|null, updated_at: string|null}';

    private const CARD = 'array{id: int, uuid: string, code: string, name: string, channel: CampaignChannel, channel_label: string, store: array{id: int, name: string}|null, starts_at: string|null, ends_at: string|null, is_active: bool, status: string, status_label: string, cost: string|null, notes: string|null, links: array{miniapp: string|null, bot: string|null, landing: string}, signups: int, created_at: string|null, updated_at: string|null, counts: array{signups: int, with_phone: int, pending: int}, collecting: bool}';

    private const ERROR = 'array{success: false, message: string, code: string, data: array{reason: string}}';

    /**
     * Campaigns
     *
     * Pages (`page`, `per_page` 1-100, default 30), newest first. Filters: `status` (`active`: switched on and not
     * ended; `inactive`: switched off or ended; `all`, the default), `channel`, `store_id` (a store's own campaigns),
     * `search` (part of the code or the name). Each row has its `links` (`miniapp`, `bot`, `landing`; the Telegram
     * links are null while the bot's username is not configured) and `signups` (accounts whose first touch is the
     * campaign). `status`: active, scheduled, ended, inactive. `cost` is a decimal string.
     *
     * `collecting`: whether attribution is switched on (ANALYTICS_ATTRIBUTION_ENABLED / ANALYTICS_ENABLED). While it
     * is false the links work and nothing is counted.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: array{data: list<' . self::ROW . '>, current_page: int, last_page: int, per_page: int, total: int, collecting: bool, statuses: array<string, string>, channels: array<string, string>}}')]
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::enum(CampaignStatusFilter::class)],
            'channel' => ['nullable', Rule::enum(CampaignChannel::class)],
            'store_id' => UzValidation::rowId(),
            'search' => 'nullable|string|max:50',
            'per_page' => 'nullable|integer|min:1|max:100',
            'page' => 'nullable|integer|min:1',
        ], UzValidation::messages());
        if (isset($filters['store_id'])) {
            $filters['store_id'] = RowId::parse($filters['store_id']);
        }

        $campaigns = app(Campaigns::class);
        $page = $campaigns->paginate($filters, $request->integer('per_page', 30) ?: 30)->withQueryString();

        return $this->success([
            'data' => $campaigns->rows($page->items()),
            'current_page' => $page->currentPage(),
            'last_page' => $page->lastPage(),
            'per_page' => $page->perPage(),
            'total' => $page->total(),
            'collecting' => AttributionRecorder::enabled(),
            'statuses' => Campaigns::STATUSES,
            'channels' => CampaignChannel::labels(),
        ]);
    }

    /**
     * Campaign card
     *
     * The row, `counts` (`signups`; `with_phone`: those of them with a phone number on the account; `pending`:
     * Telegram accounts that opened the bot link and have not registered yet) and `collecting`.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . self::CARD . '}')]
    #[ApiDocResponse(404, 'No such campaign (not_found)', type: self::ERROR)]
    public function show(int $id): JsonResponse
    {
        $campaign = app(Campaigns::class)->find($id);
        if ($campaign === null) {
            return $this->refuse('Kampaniya topilmadi.', 'not_found', 404);
        }

        return $this->success(app(Campaigns::class)->card($campaign));
    }

    /**
     * New campaign
     *
     * `name` (2-120), `channel`, `code` (3-32 of a-z, 0-9 and `_`; upper case is lowered; made by the server when
     * absent), `store_id` (a store's campaign: its link opens that store's page; empty = RIZQIM's own), `starts_at`
     * (ISO 8601, default now), `ends_at` (after the start, empty = no end), `cost` (so'm spent, decimal string),
     * `notes` (up to 2000), `reason`. Answers the card (201). 422 `code_taken`: the code exists (codes are never
     * reused, also not a switched-off campaign's); 422 `code_reserved`: a typed code of the shape `r<letters and
     * digits>_...` (the stores' own codes) for RIZQIM's campaign, or under another store's prefix, or the code
     * `other` (the landing counter's overflow bucket); 422
     * `invalid_schedule`.
     */
    #[ApiDocResponse(201, type: 'array{success: true, message: string, data: ' . self::CARD . '}')]
    #[ApiDocResponse(422, 'The code is taken (code_taken) or in the stores\' namespace (code_reserved), the end is not after the start (invalid_schedule) or a field is wrong', type: self::ERROR)]
    public function store(Request $request): JsonResponse
    {
        if (is_string($request->input('code'))) {
            $request->merge(['code' => strtolower(trim($request->input('code')))]);
        }
        $data = $request->validate([
            'name' => 'required|string|min:2|max:120',
            'channel' => ['required', Rule::enum(CampaignChannel::class)],
            'code' => ['nullable', 'string', 'regex:' . StartParam::CAMPAIGN_CODE],
            'store_id' => $this->storeRules(),
            'starts_at' => 'nullable|date',
            'ends_at' => 'nullable|date',
            'cost' => 'nullable|numeric|min:0|max:99999999999|decimal:0,2',
            'notes' => 'nullable|string|max:2000',
            'reason' => AdminRules::reason(),
        ], UzValidation::messages(['code.regex' => "Kod 3-32 ta belgi: lotin kichik harflari, raqamlar va _ bo'lishi kerak."]), $this->attributeNames());

        $campaigns = app(Campaigns::class);
        try {
            $campaign = $campaigns->create($this->normalize($data), $request->user());
        } catch (MarketingException $e) {
            return $this->refuseWith($e);
        }

        AdminAudit::for($request)->subject($campaign)->store($campaign->store_id)->changes([], $campaigns->snapshot($campaign));

        return $this->success($campaigns->card($campaign), 'Kampaniya yaratildi.', 201);
    }

    /**
     * Change a campaign
     *
     * Any of `name`, `channel`, `starts_at`, `ends_at` (null = no end), `cost`, `notes`, and `reason` (required).
     * `code` and `store_id` cannot change: sending either is a 422 (create a new campaign instead). Answers the card.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . self::CARD . '}')]
    #[ApiDocResponse(404, 'No such campaign (not_found)', type: self::ERROR)]
    #[ApiDocResponse(422, 'The end is not after the start (invalid_schedule) or a field is wrong', type: self::ERROR)]
    public function update(Request $request, int $id): JsonResponse
    {
        $data = $request->validate([
            'name' => 'sometimes|required|string|min:2|max:120',
            'channel' => ['sometimes', 'required', Rule::enum(CampaignChannel::class)],
            'starts_at' => 'sometimes|required|date',
            'ends_at' => 'sometimes|nullable|date',
            'cost' => 'sometimes|nullable|numeric|min:0|max:99999999999|decimal:0,2',
            'notes' => 'sometimes|nullable|string|max:2000',
            'code' => 'prohibited',
            'store_id' => 'prohibited',
            'reason' => AdminRules::reason(),
        ], UzValidation::messages([
            'code.prohibited' => "Kampaniya kodini o'zgartirib bo'lmaydi: yangi kampaniya yarating.",
            'store_id.prohibited' => "Kampaniya restoranini o'zgartirib bo'lmaydi: yangi kampaniya yarating.",
        ]), $this->attributeNames());

        $campaign = app(Campaigns::class)->find($id);
        if ($campaign === null) {
            return $this->refuse('Kampaniya topilmadi.', 'not_found', 404);
        }

        return $this->change($request, $campaign, $this->normalize($data), 'Kampaniya saqlandi.');
    }

    /**
     * Switch a campaign on
     *
     * `reason` required. Answers the card.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . self::CARD . '}')]
    #[ApiDocResponse(404, 'No such campaign (not_found)', type: self::ERROR)]
    public function activate(Request $request, int $id): JsonResponse
    {
        $request->validate(['reason' => AdminRules::reason()], UzValidation::messages());

        return $this->toggle($request, $id, true);
    }

    /**
     * Switch a campaign off
     *
     * Its links stop attributing at once (they still open the Mini App); what was counted stays. `reason` required.
     * Answers the card.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . self::CARD . '}')]
    #[ApiDocResponse(404, 'No such campaign (not_found)', type: self::ERROR)]
    public function deactivate(Request $request, int $id): JsonResponse
    {
        $request->validate(['reason' => AdminRules::reason()], UzValidation::messages());

        return $this->toggle($request, $id, false);
    }

    /**
     * Campaign QR code
     *
     * The QR code of one of the campaign's links as an image: `target` (`miniapp`, the default; `bot`; `landing`),
     * `format` (`svg`, the default, for print; `png`). 422 `link_unavailable` when the bot's username is not
     * configured (the Telegram links do not exist then).
     */
    #[ApiDocResponse(200, type: 'string', mediaType: 'image/svg+xml', description: 'QR kod rasmi: SVG (image/svg+xml) yoki PNG (image/png)')]
    #[ApiDocResponse(404, 'No such campaign (not_found)', type: self::ERROR)]
    #[ApiDocResponse(422, 'The link does not exist (link_unavailable) or a field is wrong', type: self::ERROR)]
    public function qr(Request $request, int $id): Response|JsonResponse
    {
        $request->validate([
            'target' => ['nullable', Rule::enum(CampaignLinkTarget::class)],
            'format' => ['nullable', Rule::enum(QrFormat::class)],
        ], UzValidation::messages());

        $campaign = app(Campaigns::class)->find($id);
        if ($campaign === null) {
            return $this->refuse('Kampaniya topilmadi.', 'not_found', 404);
        }

        $target = CampaignLinkTarget::tryFrom((string) $request->input('target')) ?? CampaignLinkTarget::MINIAPP;
        $format = QrFormat::tryFrom((string) $request->input('format')) ?? QrFormat::SVG;
        $url = app(CampaignLinks::class)->target($campaign, $target);
        if ($url === null) {
            return $this->refuse('Telegram bot nomi sozlanmagan: havola yo\'q.', 'link_unavailable', 422);
        }

        return app(CampaignQr::class)->response($url, $format, 'rizqim-' . $campaign->code . '-' . $target->value);
    }

    private function toggle(Request $request, int $id, bool $active): JsonResponse
    {
        $campaign = app(Campaigns::class)->find($id);
        if ($campaign === null) {
            return $this->refuse('Kampaniya topilmadi.', 'not_found', 404);
        }

        return $this->change($request, $campaign, ['is_active' => $active], $active ? 'Kampaniya yoqildi.' : "Kampaniya o'chirib qo'yildi.");
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function change(Request $request, Campaign $campaign, array $data, string $message): JsonResponse
    {
        $campaigns = app(Campaigns::class);
        $before = $campaigns->snapshot($campaign);
        try {
            $campaign = $campaigns->update($campaign, $data);
        } catch (MarketingException $e) {
            return $this->refuseWith($e);
        }

        $after = $campaigns->snapshot($campaign);
        AdminAudit::for($request)->subject($campaign)->store($campaign->store_id)->changes($before, $after);
        if ($before === $after) {
            AdminAudit::for($request)->skip();
        }

        return $this->success($campaigns->card($campaign), $message);
    }

    /**
     * @return array<string, string>
     */
    private function attributeNames(): array
    {
        return [
            'name' => 'Nomi', 'channel' => 'Reklama joyi', 'code' => 'Kod', 'store_id' => 'Restoran', 'starts_at' => 'Boshlanish vaqti',
            'ends_at' => 'Tugash vaqti', 'cost' => 'Xarajat', 'notes' => 'Izoh', 'reason' => 'Sabab',
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function normalize(array $data): array
    {
        unset($data['reason']);
        foreach (['starts_at', 'ends_at'] as $key) {
            if (array_key_exists($key, $data)) {
                $data[$key] = $this->utc($data[$key]);
            }
        }
        if (isset($data['store_id'])) {
            $data['store_id'] = RowId::parse($data['store_id']);
        }
        if (isset($data['cost'])) {
            $data['cost'] = (string) $data['cost'];
        }

        return $data;
    }
}
