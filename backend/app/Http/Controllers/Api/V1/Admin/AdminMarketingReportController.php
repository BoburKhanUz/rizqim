<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\CampaignChannel;
use App\Services\Admin\Marketing\CampaignReports;
use App\Services\Admin\Marketing\Campaigns;
use App\Services\Admin\Marketing\LandingReport;
use App\Services\Admin\Marketing\ReferralReport;
use App\Support\RowId;
use App\Support\UzValidation;
use Carbon\CarbonImmutable;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\QueryParameter;
use Dedoc\Scramble\Attributes\Response as ApiDocResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * T4 step 17: Marketing -> the reports of "Kampaniyalar", "Do'st taklifi" and "Sayt" (docs/API.md "Marketing").
 * Read-only, admin.marketing.view. Periods are Asia/Tashkent days `from`..`to` (YYYY-MM-DD, both included, at most 366
 * days). Counts and sums; the only personal data is the referral report's `top` list, whose phones go through
 * AdminPii (masked without admin.pii.view, revealed and audited with it). Money is a decimal string.
 */
#[Group('Admin')]
class AdminMarketingReportController extends AdminMarketingController
{
    private const ERROR = 'array{success: false, message: string, code: string, data: array{reason: string}}';

    private const INVALID = 'array{success: false, message: string, errors: array<string, list<string>>}';

    /**
     * Campaigns report
     *
     * Every campaign's figures for the period: at most 500 campaigns, those with the most sign-ups in the period
     * first. Filters: `store_id` (a store's own campaigns), `channel`. Per row — the customers who signed up in the
     * period with the campaign as their first touch: `signups`, `phone_verified` (with a verified phone now),
     * `gmv_30d` / `commission_30d` (their delivered orders placed within 30 days of the sign-up, and RIZQIM's
     * commission of those orders from the ledgers, refunds taken off) and `gmv_all` / `commission_all` (without the
     * window; from the nightly customer rollup); what happened in the period: `visits` (Mini App sessions opened by
     * the link), `landing_visits` (rizqim.uz page views with the code as utm_campaign), `first_orders` (first
     * delivered orders on the platform by the campaign's customers), `orders` (all their delivered orders);
     * `cost_per_first_order` = the campaign's cost / first_orders (null without a cost or a first order).
     * `computed_at`: when the daily figures were last counted (today's are refreshed hourly).
     * `money_computed_at`: when the customer rollup last ran (it runs at night, so today's orders are in the four
     * money fields tomorrow). While that rollup is switched off or has never run, `gmv_30d`, `gmv_all`,
     * `commission_30d` and `commission_all` are null — not counted, which is not `0.00`; show a dash.
     * `collecting` false: attribution is switched off, `rows` is empty. The campaign and the referral reports
     * overlap (an invited customer may also have come through a campaign): do not add their figures.
     */
    #[QueryParameter('from', description: 'Birinchi kun (YYYY-MM-DD, Toshkent vaqti).', type: 'string', required: true)]
    #[QueryParameter('to', description: "Oxirgi kun (YYYY-MM-DD), ko'pi bilan 366 kun.", type: 'string', required: true)]
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . CampaignReports::LIST_SHAPE . '}')]
    #[ApiDocResponse(422, 'The period or a filter is not valid', type: self::INVALID)]
    public function campaigns(Request $request): JsonResponse
    {
        [$from, $to] = $this->days($request, CampaignReports::MAX_DAYS);
        $filters = $request->validate([
            'store_id' => UzValidation::rowId(),
            'channel' => ['nullable', Rule::enum(CampaignChannel::class)],
        ], UzValidation::messages(), ['store_id' => 'Restoran', 'channel' => 'Reklama joyi']);

        return $this->success(app(CampaignReports::class)->list(
            $from,
            $to,
            isset($filters['store_id']) ? RowId::parse($filters['store_id']) : null,
            isset($filters['channel']) ? CampaignChannel::from((string) $filters['channel']) : null,
        ));
    }

    /**
     * Campaign report
     *
     * One campaign: `totals` as a row of the campaigns report, and `series` with every day of the period — `visits`,
     * `landing_visits`, `signups` (accounts created that day), `first_orders`, `orders`, and `gmv` / `commission` of
     * that day's delivered orders by the campaign's customers (commission from the ledgers, as it stands now).
     * `window_days`: the window of `gmv_30d` / `commission_30d` (30). `campaign.cost`: so'm spent, as typed on the
     * campaign (a note, not ledger money). `money_computed_at` and the four nullable money totals are as in the
     * campaigns report; the days' `gmv` / `commission` are always counted. `collecting` false: attribution is
     * switched off and everything is 0.
     */
    #[QueryParameter('from', description: 'Birinchi kun (YYYY-MM-DD, Toshkent vaqti).', type: 'string', required: true)]
    #[QueryParameter('to', description: "Oxirgi kun (YYYY-MM-DD), ko'pi bilan 366 kun.", type: 'string', required: true)]
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . CampaignReports::ONE_SHAPE . '}')]
    #[ApiDocResponse(404, 'No such campaign (not_found)', type: self::ERROR)]
    #[ApiDocResponse(422, 'The period is not valid', type: self::INVALID)]
    public function campaign(Request $request, int $id): JsonResponse
    {
        $campaign = app(Campaigns::class)->find($id);
        if ($campaign === null) {
            return $this->refuse('Kampaniya topilmadi.', 'not_found', 404);
        }
        [$from, $to] = $this->days($request, CampaignReports::MAX_DAYS);

        return $this->success(app(CampaignReports::class)->one($campaign, $from, $to));
    }

    /**
     * Referral report
     *
     * "Do'st taklifi" for the period. `referred_signups`: accounts created with a referrer; `referrers`: how many
     * different people invited them (a removed account is counted on neither side). `referred_first_orders`: invited
     * customers whose first delivered order on the platform was placed in the period; with
     * `first_orders_computed_at` set it comes from the nightly customer rollup as of that moment (a first order of
     * today is counted tomorrow), with null it is counted from the orders now. `referred_gmv`: the total of the
     * delivered orders invited customers placed in the period.
     * `rewards`: the ledger's bonus rows written in the period, the same rows as Moliya -> Keshbek: `platform_paid`
     * (RIZQIM paid), `legacy_store_paid` (the old ones a store paid), `clawed_back` (taken back; shown apart, not
     * subtracted); `count` / `amount` = platform_paid + legacy_store_paid. `top`: the 20 people who invited the most
     * accounts in the period — `invited`, `rewarded` (the period's bonus rows that were theirs) and `reward_amount`
     * (their sum less what was taken back; a bonus row belongs to the customer's referrer as it is now); `phone` is
     * masked without admin.pii.view (a reveal is audited). Not gated by the statistics switch: it reads the accounts
     * and the ledger. The counts are remembered for two minutes per period. The referral and the campaign reports
     * overlap: do not add their figures.
     */
    #[QueryParameter('from', description: 'Birinchi kun (YYYY-MM-DD, Toshkent vaqti).', type: 'string', required: true)]
    #[QueryParameter('to', description: "Oxirgi kun (YYYY-MM-DD), ko'pi bilan 366 kun.", type: 'string', required: true)]
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . ReferralReport::SHAPE . '}')]
    #[ApiDocResponse(422, 'The period is not valid', type: self::INVALID)]
    public function referrals(Request $request): JsonResponse
    {
        [$from, $to] = $this->days($request, ReferralReport::MAX_DAYS);

        return $this->success(app(ReferralReport::class)->report($from, $to, $this->member($request)));
    }

    /**
     * Landing report
     *
     * "Sayt": rizqim.uz page views in the period, from the daily counter (no cookie, identifier or address is stored,
     * so a view is a page load, not a person; `period.basis` is `received_at`). `total`, `series` (every day), and the
     * 50 biggest groups of each breakdown: `by_path`, `by_source` (`utm_source` + `utm_medium`; both empty: no utm
     * marks), `by_campaign` (`utm_campaign`, with RIZQIM's campaign when the code is one), `by_referrer` (the host the
     * visitor came from), `by_lang`. The value `other` is the counter's bucket for values past its daily limit.
     * `collecting`: whether the counter is switched on now; what was counted before is shown either way.
     */
    #[QueryParameter('from', description: 'Birinchi kun (YYYY-MM-DD, Toshkent vaqti).', type: 'string', required: true)]
    #[QueryParameter('to', description: "Oxirgi kun (YYYY-MM-DD), ko'pi bilan 366 kun.", type: 'string', required: true)]
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . LandingReport::SHAPE . '}')]
    #[ApiDocResponse(422, 'The period is not valid', type: self::INVALID)]
    public function landing(Request $request): JsonResponse
    {
        [$from, $to] = $this->days($request, LandingReport::MAX_DAYS);

        return $this->success(app(LandingReport::class)->report($from, $to));
    }

    /**
     * `from`..`to`, both required, at most $max days.
     *
     * @return array{0: string, 1: string}
     */
    private function days(Request $request, int $max): array
    {
        $data = $request->validate(self::periodRules($request, $max), UzValidation::messages(), ['from' => 'Boshlanish sanasi', 'to' => 'Tugash sanasi']);

        return [(string) $data['from'], (string) $data['to']];
    }

    /**
     * The rules of a `from`..`to` period of at most $max days (also the campaigns export's).
     *
     * @return array<string, list<mixed>>
     */
    public static function periodRules(Request $request, int $max): array
    {
        return [
            'from' => ['required', 'date_format:Y-m-d', 'after_or_equal:2020-01-01'],
            'to' => [
                'required', 'date_format:Y-m-d', 'after_or_equal:from', 'before_or_equal:2100-01-01',
                function (string $attribute, mixed $value, \Closure $fail) use ($request, $max) {
                    $from = $request->input('from');
                    if (is_string($from) && is_string($value) && CarbonImmutable::hasFormat($from, 'Y-m-d') && CarbonImmutable::hasFormat($value, 'Y-m-d')
                        && CarbonImmutable::parse($from)->diffInDays(CarbonImmutable::parse($value)) + 1 > $max) {
                        $fail("Davr ko'pi bilan {$max} kun bo'lishi mumkin.");
                    }
                },
            ],
        ];
    }
}
