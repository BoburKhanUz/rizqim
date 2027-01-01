<?php

namespace App\Http\Controllers\Api\V1\Management;

use App\Domain\Analytics\Attribution\AttributionRecorder;
use App\Enums\OwnerCampaignChannel;
use App\Enums\QrFormat;
use App\Models\Campaign;
use App\Services\Admin\Marketing\CampaignQr;
use App\Services\Admin\Marketing\Campaigns;
use App\Services\Admin\Marketing\MarketingException;
use App\Services\Audit\AuditLogger;
use App\Services\Store\StoreCampaigns;
use App\Support\UzValidation;
use Carbon\Carbon;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\QueryParameter;
use Dedoc\Scramble\Attributes\Response as ApiDocResponse;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/**
 * T3 step 21: the store's own customer link, its QR code and its own campaigns (partner web "Marketing").
 *
 * Read: `reports.view`; change: `settings.manage`, never from a staff PIN session. Store-wide: a caller bound to one
 * branch is refused, 403 `store_wide_report` on the reads (the link, its QR code, the list: the same reason as the
 * period statement, StatementController) and 403 `store_wide_only` on the changes. Every change is audited
 * (`marketing.campaign.*`). Counts only, and only from this store's own orders (StoreCampaigns): no customer is
 * named. Another store's campaign is a 404, and so is an id beyond the column.
 *
 * T4 step 17: a campaign's report by day (`reports.view`, store-wide like the other reads).
 */
#[Group('Owner: marketing', "Restoran havolasi, QR kodi va o'z kampaniyalari (T3, 21-qadam).")]
class OwnerMarketingController extends ManagementController
{
    private const STORE_WIDE = "Marketing bo'limi butun restoran uchun: uni faqat restoran egasi yoki butun restoran menejeri ko'radi va o'zgartiradi.";

    private const ERROR = 'array{success: false, message: string, data: array{reason: string}}';

    /**
     * The store's customer link
     *
     * `links`: the store's own link (`s_<uuid>`) — `miniapp` opens the Mini App on the store's page, `bot` opens the
     * bot first (both null while the platform's bot is not configured). `counts`: customers who registered through
     * the bare link; `totals`: through the link or any of the store's campaigns. In both: `signups` (new accounts),
     * `customers_ordered` and `orders` (this store's delivered orders by those customers) and `revenue` (their total,
     * a decimal string). `collecting`: whether counting is switched on platform-wide; while false the link works and
     * the counts stay 0.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: array{links: array{miniapp: string|null, bot: string|null}, counts: ' . StoreCampaigns::COUNTS . ', totals: ' . StoreCampaigns::COUNTS . ', collecting: bool}}')]
    #[ApiDocResponse(403, 'A caller bound to one branch (store_wide_report)', type: self::ERROR)]
    public function link(Request $request): JsonResponse
    {
        $this->assertStoreWideReader($request);

        return $this->success(app(StoreCampaigns::class)->link($this->currentStore($request)));
    }

    /**
     * QR code of the store's link
     *
     * The Mini App link as an image: the store's own link, or one of its campaigns' with `campaign_id`. `format`:
     * `svg` (default, for print) or `png`. 404 for a campaign that is not this store's; 422 `link_unavailable` while
     * the platform's bot is not configured. `campaign_id` is at most 2147483647 (422 beyond it).
     */
    #[ApiDocResponse(200, type: 'string', mediaType: 'image/svg+xml', description: 'QR kod rasmi: SVG (image/svg+xml) yoki PNG (image/png)')]
    #[ApiDocResponse(403, 'A caller bound to one branch (store_wide_report)', type: self::ERROR)]
    #[ApiDocResponse(404, 'No such campaign of this store', type: self::ERROR)]
    #[ApiDocResponse(422, 'The link does not exist yet (link_unavailable) or a field is wrong', type: self::ERROR)]
    public function qr(Request $request): Response|JsonResponse
    {
        $this->assertStoreWideReader($request);
        $request->validate([
            // campaigns.id is a 4-byte integer
            'campaign_id' => ['nullable', 'integer', 'min:1', 'max:' . Campaigns::MAX_ID],
            'format' => ['nullable', Rule::enum(QrFormat::class)],
        ], UzValidation::messages(), ['campaign_id' => 'Kampaniya', 'format' => 'Format']);

        $campaignId = $request->filled('campaign_id') ? (int) $request->input('campaign_id') : null;
        $target = app(StoreCampaigns::class)->qrTarget($this->currentStore($request), $campaignId);
        if ($target === null) {
            return $this->error('Kampaniya topilmadi.', [], 404);
        }
        if ($target['url'] === null) {
            return $this->error('Telegram bot sozlanmagan: havola hali yo\'q.', ['reason' => 'link_unavailable'], 422);
        }

        return app(CampaignQr::class)->response($target['url'], QrFormat::tryFrom((string) $request->input('format')) ?? QrFormat::SVG, $target['name']);
    }

    /**
     * The store's campaigns
     *
     * Newest first, each with its `links` and `counts` (as the store link's). `status`: active, scheduled, ended,
     * inactive. `limit`: how many campaigns may be switched on at once; `total_limit`: how many a store may have in
     * all (they are never deleted). `collecting` as on the link.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: array{data: list<' . StoreCampaigns::ROW . '>, limit: int, total_limit: int, collecting: bool}}')]
    #[ApiDocResponse(403, 'A caller bound to one branch (store_wide_report)', type: self::ERROR)]
    public function campaigns(Request $request): JsonResponse
    {
        $this->assertStoreWideReader($request);

        return $this->success([
            'data' => app(StoreCampaigns::class)->list($this->currentStore($request)),
            'limit' => StoreCampaigns::MAX_ACTIVE,
            'total_limit' => StoreCampaigns::MAX_TOTAL,
            'collecting' => AttributionRecorder::enabled(),
        ]);
    }

    /**
     * New campaign of the store
     *
     * `name` (2-120), `channel`, `ends_at` (ISO 8601, in the future; empty = no end). The code is made by the server
     * and never changes; the link opens this store's page. 422 `campaign_limit`: 20 campaigns are switched on already;
     * 422 `campaign_total_limit`: the store has 200 campaigns in all (they are never deleted: reuse one). Audited
     * (`marketing.campaign.created`).
     */
    #[ApiDocResponse(201, type: 'array{success: true, message: string, data: ' . StoreCampaigns::ROW . '}')]
    #[ApiDocResponse(422, 'Too many campaigns (campaign_limit, campaign_total_limit) or a field is wrong', type: self::ERROR)]
    public function store(Request $request): JsonResponse
    {
        $this->assertStoreWide($request, self::STORE_WIDE);
        $store = $this->currentStore($request);
        $data = $request->validate([
            'name' => 'required|string|min:2|max:120',
            'channel' => ['required', Rule::enum(OwnerCampaignChannel::class)],
            'ends_at' => 'nullable|date|after:now',
        ], UzValidation::messages(['ends_at.after' => "Tugash vaqti kelajakda bo'lishi kerak."]), $this->attributeNames());

        $campaigns = app(StoreCampaigns::class);
        try {
            $campaign = $campaigns->create($store, [
                'name' => (string) $data['name'],
                'channel' => (string) $data['channel'],
                'ends_at' => $this->utc($data['ends_at'] ?? null),
            ], $request->user());
        } catch (MarketingException $e) {
            return $this->error($e->getMessage(), ['reason' => $e->reason], $e->status);
        }
        $this->audit($request, 'marketing.campaign.created', $campaign, [], $campaigns->snapshot($campaign));

        return $this->success($campaigns->present($campaign), 'Kampaniya yaratildi.', 201);
    }

    /**
     * Change a campaign of the store
     *
     * `name` and/or `ends_at` (null = no end). The code, the channel and the link never change. 404 for a campaign
     * that is not this store's. An `ends_at` that brings an ended campaign back counts it against the limit like a
     * new one: 422 `campaign_limit` when 20 others are switched on. Audited (`marketing.campaign.updated`).
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . StoreCampaigns::ROW . '}')]
    #[ApiDocResponse(404, 'No such campaign of this store', type: self::ERROR)]
    #[ApiDocResponse(422, 'Bringing it back would pass the limit (campaign_limit), or a field is wrong', type: self::ERROR)]
    public function update(Request $request, int $id): JsonResponse
    {
        $this->assertStoreWide($request, self::STORE_WIDE);
        $campaign = $this->campaign($request, $id);
        $data = $request->validate([
            'name' => 'sometimes|required|string|min:2|max:120',
            'ends_at' => 'sometimes|nullable|date',
        ], UzValidation::messages(), $this->attributeNames());
        if (array_key_exists('ends_at', $data)) {
            $data['ends_at'] = $this->utc($data['ends_at']);
        }

        return $this->change($request, $campaign, $data, 'marketing.campaign.updated', 'Kampaniya saqlandi.');
    }

    /**
     * Switch a campaign of the store off
     *
     * Its link stops counting at once: it keeps opening the Mini App (the home page), nothing is counted and no store
     * is named for it; what was counted stays. A campaign is never deleted. 404 for a campaign that is not this store's. Audited
     * (`marketing.campaign.deactivated`).
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . StoreCampaigns::ROW . '}')]
    #[ApiDocResponse(404, 'No such campaign of this store', type: self::ERROR)]
    public function deactivate(Request $request, int $id): JsonResponse
    {
        $this->assertStoreWide($request, self::STORE_WIDE);

        return $this->change($request, $this->campaign($request, $id), ['is_active' => false], 'marketing.campaign.deactivated', "Kampaniya o'chirib qo'yildi.");
    }

    // --- T4 step 17 (B5) ---

    /**
     * Report of a campaign of the store
     *
     * One campaign by day, for the days `from`..`to` (YYYY-MM-DD, the store's calendar, at most 366 days). `series`
     * has every day: `signups` (accounts whose first touch was the campaign, created that day), `orders` and
     * `revenue` (this store's delivered orders placed that day by the campaign's customers — orders the customer
     * placed in the Mini App or the mobile app, never an order opened at the till; revenue is their total, a decimal
     * string) by the store's own calendar (`period.timezone`), and `visits` (Mini App sessions opened by the
     * campaign's link), which are counted once an hour by Asia/Tashkent days whatever the store's timezone: for a
     * store in another timezone a day's `visits` are those of the Tashkent day with the same date. `totals` are the
     * sums of the days, and `customers_ordered` is how many different customers placed those orders. Counts only: no
     * customer is named; RIZQIM's commission, the campaign's cost and other stores' orders are never in it.
     * `collecting` false: counting is switched off platform-wide and everything is 0. 404 for a campaign that is not
     * this store's. 403 `staff_session_not_allowed` from a staff PIN session on a terminal (a money view, as the
     * day report); 403 `store_wide_report` for a caller bound to one branch.
     */
    #[QueryParameter('from', description: 'Birinchi kun (YYYY-MM-DD).', type: 'string')]
    #[QueryParameter('to', description: "Oxirgi kun (YYYY-MM-DD), ko'pi bilan 366 kun.", type: 'string')]
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . StoreCampaigns::REPORT . '}')]
    #[ApiDocResponse(403, 'A caller bound to one branch (store_wide_report) or a staff PIN session on a terminal (staff_session_not_allowed)', type: self::ERROR)]
    #[ApiDocResponse(404, 'No such campaign of this store', type: self::ERROR)]
    #[ApiDocResponse(422, 'The period is not valid', type: 'array{success: false, message: string, errors: array<string, list<string>>}')]
    public function report(Request $request, int $id): JsonResponse
    {
        $this->assertStoreWideReader($request);
        $campaign = $this->campaign($request, $id);
        $data = $request->validate([
            'from' => ['required', 'date_format:Y-m-d', 'after_or_equal:2020-01-01'],
            'to' => [
                'required', 'date_format:Y-m-d', 'after_or_equal:from', 'before_or_equal:2100-01-01',
                function (string $attribute, mixed $value, \Closure $fail) use ($request) {
                    $from = $request->input('from');
                    if (is_string($from) && is_string($value) && Carbon::hasFormat($from, 'Y-m-d') && Carbon::hasFormat($value, 'Y-m-d')
                        && Carbon::parse($from)->diffInDays(Carbon::parse($value)) + 1 > StoreCampaigns::REPORT_MAX_DAYS) {
                        $fail("Davr ko'pi bilan " . StoreCampaigns::REPORT_MAX_DAYS . " kun bo'lishi mumkin.");
                    }
                },
            ],
        ], UzValidation::messages(), ['from' => 'Boshlanish sanasi', 'to' => 'Tugash sanasi']);

        return $this->success(app(StoreCampaigns::class)->report($this->currentStore($request), $campaign, (string) $data['from'], (string) $data['to']));
    }

    // --- end T4 step 17 ---

    /**
     * @param  array<string, mixed>  $data
     */
    private function change(Request $request, Campaign $campaign, array $data, string $action, string $message): JsonResponse
    {
        $campaigns = app(StoreCampaigns::class);
        $before = $campaigns->snapshot($campaign);
        try {
            $campaign = $campaigns->update($campaign, $data);
        } catch (MarketingException $e) {
            return $this->error($e->getMessage(), ['reason' => $e->reason], $e->status);
        }
        $after = $campaigns->snapshot($campaign);
        if ($before !== $after) {
            $this->audit($request, $action, $campaign, $before, $after);
        }

        return $this->success($campaigns->present($campaign), $message);
    }

    /**
     * The reads are a store-wide report: a caller bound to one branch is refused with the reason the period statement
     * uses (StatementController), so the panels handle both the same way. The changes keep `store_wide_only`.
     */
    private function assertStoreWideReader(Request $request): void
    {
        try {
            $this->assertStoreWide($request, self::STORE_WIDE);
        } catch (HttpResponseException $e) {
            throw new HttpResponseException($this->error(self::STORE_WIDE, ['reason' => 'store_wide_report'], 403));
        }
    }

    /** The store's own campaign; another store's (or RIZQIM's) is not found */
    private function campaign(Request $request, int $id): Campaign
    {
        $campaign = app(StoreCampaigns::class)->find($this->currentStore($request), $id);
        if ($campaign === null) {
            throw new HttpResponseException($this->error('Kampaniya topilmadi.', [], 404));
        }

        return $campaign;
    }

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     */
    private function audit(Request $request, string $action, Campaign $campaign, array $before, array $after): void
    {
        app(AuditLogger::class)->record($action, $campaign, $before, $after, [], ['actor' => $request->user(), 'store_id' => (int) $campaign->store_id, 'branch_id' => null]);
    }

    private function utc(mixed $value): ?Carbon
    {
        return is_string($value) && $value !== '' ? Carbon::parse($value)->utc() : null;
    }

    /**
     * @return array<string, string>
     */
    private function attributeNames(): array
    {
        return ['name' => 'Nomi', 'channel' => 'Reklama joyi', 'ends_at' => 'Tugash vaqti'];
    }
}
