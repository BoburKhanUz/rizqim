<?php

namespace App\Http\Controllers\Api\V1\Management;

use App\Models\Store;
use App\Models\User;
use App\Services\Order\FunnelReportService;
use App\Services\Order\SalesReportService;
use App\Support\UzValidation;
use Carbon\CarbonImmutable;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\QueryParameter;
use Dedoc\Scramble\Attributes\Response as ApiDocResponse;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * T4 step 16 (docs/ANALYTICS_PLAN.md 4.1): the store's own Mini App funnel and menu conversion for the partner web
 * "Voronka" (reports.view). Counts of sessions, never a customer. Store-wide: the counts are kept per store, so a
 * caller bound to one branch is refused (403 `store_wide_report`, as the period statement). Whole, finished ISO weeks
 * only, and only weeks with at least `min_group` different customers (FunnelReportService). Read from the nightly
 * rollups.
 */
#[Group('Owner: reports', "Savdo hisobotlari: davr, eng ko'p sotilganlar, kanal va filial bo'yicha, CSV eksport (P2-12).")]
class FunnelReportController extends ManagementController
{
    public const STORE_WIDE = "Bu hisobot butun restoran bo'yicha hisoblanadi: uni filialga biriktirilmagan xodim ko'ra oladi.";

    private const ERROR = 'array{success: false, message: string, data: array{reason: string}}';

    /**
     * Mini App funnel of the store
     *
     * How many Mini App sessions reached each step at this store: opened the store's page (`store_view`: any activity
     * at the store), added to the cart, pressed "order", placed the order, the order was confirmed and delivered (as
     * the orders are now). `confirmed` depends on the payment method: an online payment is confirmed when it is paid,
     * whatever the restaurant did; any other order (cash, card at the door) when the restaurant accepted it. A later
     * step implies the earlier ones (a session that ordered from a cart kept from yesterday still counts in "added to
     * the cart"), so no step is larger than the one before. One customer adds at most 3 sessions a week to each
     * count. `of_previous` and `of_first` are percents with one decimal, null when the base is 0. Staff accounts are
     * never counted.
     *
     * `from`..`to` (at most 366 days) is widened to whole weeks, Monday to Sunday of the store's time zone (`period`;
     * at most 53 widened weeks). A week is `shown` only when it has ended (a running week is never shown, not even
     * in part: `reason` `not_finished`) and at least `min_group` different customers visited the store in it;
     * otherwise its counts are null and it is left out of `steps` (`reason` `below_minimum`: too few visitors, none,
     * or the week ended a few hours ago and is counted in the night). `suppressed_weeks`: the weeks not shown, for
     * either reason. A week is counted in the night after its Sunday and again the next night; after that its
     * numbers never change. `orders_without_session`: customer orders of the week from the Mini App or the mobile
     * app whose session is unknown (they are in the sales reports, not in the steps). `data_since`: the store's first
     * shown week, whatever period is asked. `collecting` false: the statistics are switched off platform-wide and
     * everything is empty.
     */
    #[QueryParameter('from', description: 'Birinchi kun (YYYY-MM-DD); haftaning dushanbasigacha kengaytiriladi.', type: 'string')]
    #[QueryParameter('to', description: 'Oxirgi kun (YYYY-MM-DD); haftaning yakshanbasigacha kengaytiriladi. Ko\'pi bilan 53 hafta.', type: 'string')]
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . FunnelReportService::FUNNEL . '}')]
    #[ApiDocResponse(403, 'A caller bound to one branch (store_wide_report)', type: self::ERROR)]
    public function funnel(Request $request): JsonResponse
    {
        $this->assertStoreWideReader($request);
        [$store, $from, $to] = $this->weeks($request);

        return $this->success(app(FunnelReportService::class)->funnel($store, $from, $to));
    }

    /**
     * Menu conversion
     *
     * Per dish, in the weeks shown by the funnel (same widening, same rules: a running week or a week with too few
     * visitors adds nothing): sessions that opened the dish (`view_sessions`), sessions that added it to the cart,
     * and the quantity sold in delivered Mini App orders placed on those days. A dish with fewer than 2 viewing
     * sessions in those weeks is left out. `cart_rate` = cart ÷ views in percent (it can pass 100: a dish is also
     * added straight from the menu, without opening it). The days are added up, so a customer coming back on another
     * day is counted again. Most viewed first, `limit` 1–100 (default 50). A dish removed from the menu is named
     * "O'chirilgan taom".
     */
    #[QueryParameter('from', description: 'Birinchi kun (YYYY-MM-DD); haftaning dushanbasigacha kengaytiriladi.', type: 'string')]
    #[QueryParameter('to', description: 'Oxirgi kun (YYYY-MM-DD); haftaning yakshanbasigacha kengaytiriladi. Ko\'pi bilan 53 hafta.', type: 'string')]
    #[QueryParameter('limit', description: '1–100, standart 50.', type: 'int', required: false)]
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . FunnelReportService::MENU . '}')]
    #[ApiDocResponse(403, 'A caller bound to one branch (store_wide_report)', type: self::ERROR)]
    public function menuConversion(Request $request): JsonResponse
    {
        $this->assertStoreWideReader($request);
        [$store, $from, $to] = $this->weeks($request, ['limit' => 'nullable|integer|between:1,' . FunnelReportService::MENU_LIMIT_MAX]);

        return $this->success(app(FunnelReportService::class)->menuConversion($store, $from, $to, $request->integer('limit', FunnelReportService::MENU_LIMIT_DEFAULT)));
    }

    /**
     * Validates the period and resolves the store. The days are only checked here; the service widens them to weeks.
     *
     * @param  array<string, string>  $extra
     * @return array{0: Store, 1: string, 2: string}
     */
    private function weeks(Request $request, array $extra = []): array
    {
        $request->validate([
            'from' => 'required|date_format:Y-m-d|after_or_equal:2020-01-01',
            'to' => 'required|date_format:Y-m-d|after_or_equal:from|before_or_equal:2100-01-01',
        ] + $extra, UzValidation::messages([
            'from.required' => 'Davrning boshlanish sanasini kiriting.',
            'to.required' => 'Davrning tugash sanasini kiriting.',
            'from.date_format' => "Boshlanish sanasi noto'g'ri (YYYY-MM-DD).",
            'from.after_or_equal' => "Boshlanish sanasi noto'g'ri (YYYY-MM-DD).",
            'to.date_format' => "Tugash sanasi noto'g'ri (YYYY-MM-DD).",
            'to.before_or_equal' => "Tugash sanasi noto'g'ri (YYYY-MM-DD).",
            'to.after_or_equal' => "Tugash sanasi boshlanish sanasidan oldin bo'lishi mumkin emas.",
        ]), ['limit' => 'Soni']);

        $from = (string) $request->input('from');
        $to = (string) $request->input('to');
        self::assertWeeks($from, $to);

        return [$this->currentStore($request), $from, $to];
    }

    /** 422 unless the days are at most 366 (SalesReportService::MAX_RANGE_DAYS) and widen to at most 53 weeks (FunnelReportService::MAX_WEEKS) */
    public static function assertWeeks(string $from, string $to): void
    {
        $days = (int) CarbonImmutable::createFromFormat('!Y-m-d', $from, 'UTC')->diffInDays(CarbonImmutable::createFromFormat('!Y-m-d', $to, 'UTC')) + 1;
        $first = CarbonImmutable::createFromFormat('!Y-m-d', \App\Domain\Analytics\Funnel\FunnelAggregator::monday($from), 'UTC');
        $last = CarbonImmutable::createFromFormat('!Y-m-d', \App\Domain\Analytics\Funnel\FunnelAggregator::monday($to), 'UTC');
        if ($days > SalesReportService::MAX_RANGE_DAYS || (int) $first->diffInDays($last) / 7 + 1 > FunnelReportService::MAX_WEEKS) {
            throw ValidationException::withMessages(['to' => 'Davr ko\'pi bilan ' . FunnelReportService::MAX_WEEKS . ' hafta bo\'lishi mumkin.']);
        }
    }

    /** A caller bound to one branch (or acting on one branch's terminal) is refused: 403 `store_wide_report` */
    private function assertStoreWideReader(Request $request): void
    {
        $user = $request->user();
        if (!$user instanceof User || $this->permissions->actingBranchId($user) !== null) {
            throw new HttpResponseException($this->error(self::STORE_WIDE, ['reason' => 'store_wide_report'], 403));
        }
    }
}
