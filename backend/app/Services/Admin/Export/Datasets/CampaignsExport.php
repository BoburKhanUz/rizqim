<?php

namespace App\Services\Admin\Export\Datasets;

use App\Enums\CampaignChannel;
use App\Models\Campaign;
use App\Models\User;
use App\Services\Admin\Export\ExportCells;
use App\Services\Admin\Export\ExportDataset;
use App\Services\Admin\Marketing\CampaignReports;
use App\Services\Admin\Marketing\Campaigns;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

/**
 * T4 step 17: Marketing -> Kampaniyalar hisoboti -> Excel. Every campaign under the report's filters (`store_id`,
 * `channel`), newest first, with its figures for the days `from`..`to` (CampaignReports::figures, a page of
 * campaigns at a time). Counts and sums only: no personal data is in the file. The four money columns of the
 * customers (GMV and commission, 30 days and all) are empty, not 0, while the customer rollup is switched off or has
 * not run (CampaignReports::money); the info sheet and the audit entry say so.
 */
final class CampaignsExport extends ExportDataset
{
    /** @var array<int, array<string, int|string|null>> */
    private array $totals = [];

    private string $from = '';

    private string $to = '';

    /** @var array{known: bool, computed_at: string|null}|null the customer rollup's state, read once a file */
    private ?array $money = null;

    public function __construct(
        private readonly CampaignReports $reports,
        private readonly Campaigns $campaigns,
    ) {}

    public function key(): string
    {
        return 'campaigns';
    }

    public function sheet(): string
    {
        return 'Kampaniyalar';
    }

    public function label(): string
    {
        return 'Marketing: kampaniyalar hisoboti';
    }

    public function rules(): array
    {
        return [
            // The length of the period is checked by the controller (AdminMarketingReportController::periodRules)
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'store_id' => 'nullable|integer|min:1|max:999999999999999999',
            'channel' => ['nullable', Rule::enum(CampaignChannel::class)],
        ];
    }

    public function headers(): array
    {
        return [
            'ID', 'Kod', 'Nomi', 'Reklama joyi', 'Restoran', 'Holat', "Xarajat (so'm)", 'Tashriflar (Mini App)', 'Tashriflar (sayt)', "Ro'yxatdan o'tganlar",
            'Telefon tasdiqlaganlar', 'Birinchi buyurtmalar', 'Buyurtmalar', "GMV, 30 kun (so'm)", "GMV, hammasi (so'm)", "Komissiya, 30 kun (so'm)",
            "Komissiya, hammasi (so'm)", "Bir mijoz narxi (so'm)",
        ];
    }

    public function query(array $filters, User $viewer): Builder
    {
        $this->from = (string) $filters['from'];
        $this->to = (string) $filters['to'];

        return $this->reports->query(
            isset($filters['store_id']) ? (int) $filters['store_id'] : null,
            isset($filters['channel']) ? CampaignChannel::from((string) $filters['channel']) : null,
        );
    }

    public function keyColumn(): string
    {
        return 'campaigns.id';
    }

    public function with(): array
    {
        return ['store' => fn ($store) => $store->withTrashed()->select(['id', 'name'])];
    }

    public function prepare(Collection $records): void
    {
        /** @var array<int, Campaign> $campaigns */
        $campaigns = $records->all();
        $this->totals = $this->reports->figures($campaigns, $this->from, $this->to)['totals'];
    }

    public function row(Model $record, ExportCells $cells): array
    {
        /** @var Campaign $campaign */
        $campaign = $record;
        $totals = $this->totals[(int) $campaign->id] ?? [];

        return [
            (int) $campaign->id,
            $cells->text($campaign->code),
            $cells->text($campaign->name),
            $cells->text($campaign->channel->label()),
            $cells->text($campaign->store?->name),
            $cells->text(Campaigns::STATUSES[$this->campaigns->status($campaign, now())] ?? null),
            $cells->money($campaign->cost),
            $cells->number($totals['visits'] ?? 0),
            $cells->number($totals['landing_visits'] ?? 0),
            $cells->number($totals['signups'] ?? 0),
            $cells->number($totals['phone_verified'] ?? 0),
            $cells->number($totals['first_orders'] ?? 0),
            $cells->number($totals['orders'] ?? 0),
            $cells->money($totals['gmv_30d'] ?? null),
            $cells->money($totals['gmv_all'] ?? null),
            $cells->money($totals['commission_30d'] ?? null),
            $cells->money($totals['commission_all'] ?? null),
            $cells->money($totals['cost_per_first_order'] ?? null),
        ];
    }

    public function describe(array $filters): array
    {
        // `from` and `to` as they were asked (the exporter's audit entry keeps a date: XlsxExporter::withoutPhones)
        $described = parent::describe($filters) + ['timezone' => CampaignReports::TIMEZONE];
        if (!CampaignReports::enabled()) {
            $described['eslatma'] = "Statistika yoqilmagan: ko'rsatkichlar 0.";

            return $described;
        }
        $this->money ??= CampaignReports::money();
        if (!$this->money['known']) {
            $described['pul'] = "Mijozlar jamlanmasi o'chiq yoki hali ishlamagan: GMV va komissiya (30 kun, hammasi) ustunlari bo'sh — 0 emas, hisoblanmagan."
                . ($this->money['computed_at'] === null ? '' : " Oxirgi hisob: {$this->money['computed_at']}.");
        }

        return $described;
    }
}
