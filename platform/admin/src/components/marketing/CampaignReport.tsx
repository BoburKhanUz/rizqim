'use client';

import { useState } from 'react';
import { FileSpreadsheet } from 'lucide-react';
import { Button, Card, cx, CardSkeletons, Dialog, FormError, InlineError, formatNumber } from '@rizqim/ui';
import { ApiError, saveFile } from '@/lib/api/client';
import { downloadCampaignsExport, useCampaignReport, useCampaignReports, type CampaignReportOne, type CampaignTotals } from '@/lib/api/marketing';
import { errorText } from '@/lib/errors';
import { when } from '@/lib/format';
import { useCan } from '../AuthProvider';
import { useT } from '../I18nProvider';
import { BarChart, type BarPoint } from '../metrics/BarChart';
import { DataTable, Td, Th } from '../metrics/DataTable';
import { CHANNEL_LABEL, money } from './marketingModel';
import { Chip, ChipRow } from './MarketingParts';
import { Figure, NotCollecting, RangeFields, Tile, useReportRange } from './ReportParts';

// Kampaniya hisoboti (T4 step 17): the list of every campaign for a period (opened from the "Kampaniyalar" tab) and one campaign's
// day-by-day report. Customer figures are for those who signed up in the period; the money is from the nightly customer rollup and
// is null ("Hali hisoblanmagan") while that is off. Reading needs marketing.view; the Excel file also the export permission.

const SERIES = ['visits', 'signups', 'first_orders', 'orders'] as const;
type SeriesKey = (typeof SERIES)[number];
const SERIES_LABEL = { visits: 'marketing_rep_visits', signups: 'marketing_rep_signups', first_orders: 'marketing_rep_firstOrders', orders: 'marketing_rep_orders' } as const;

const n = (value: number) => formatNumber(value, 'uz');

export function CampaignReportPanel({ onOpen }: { onOpen: (id: number) => void }) {
  const t = useT();
  const { can } = useCan();
  const { range, setRange, problem, valid } = useReportRange();
  const report = useCampaignReports(range, valid);
  const data = report.data;
  const [exporting, setExporting] = useState(false);
  const [exportError, setExportError] = useState<string | null>(null);
  const [exported, setExported] = useState(false);

  const exportFile = async () => {
    setExporting(true);
    setExportError(null);
    setExported(false);
    try {
      saveFile(await downloadCampaignsExport(range));
      setExported(true);
    } catch (error) {
      setExportError(error instanceof ApiError && error.status === 429 ? t('metrics_exportRate') : errorText(error, t));
    } finally {
      setExporting(false);
    }
  };

  return (
    <Card className={cx('flex flex-col gap-3', report.isPlaceholderData && 'opacity-60')} aria-busy={report.isPlaceholderData || undefined} data-testid="campaign-report-panel">
      <h2 className="text-headline font-bold text-fg">{t('marketing_rep_listTitle')}</h2>
      <RangeFields range={range} onChange={setRange} problem={problem}>
        {can('export') && (
          <Button variant="secondary" icon={FileSpreadsheet} loading={exporting} disabled={!valid || !data} onClick={() => void exportFile()}>
            {t('metrics_export')}
          </Button>
        )}
      </RangeFields>
      <FormError message={exportError} />
      {exported && (
        <p role="status" className="text-footnote font-bold text-success-soft-fg">
          {t('metrics_exportDoneNoCount')}
        </p>
      )}
      {!valid ? null : report.isError ? (
        <InlineError title={t('marketing_loadError')} message={errorText(report.error, t)} retryLabel={t('retry')} retrying={report.isFetching} onRetry={() => void report.refetch()} />
      ) : !data ? (
        <CardSkeletons count={2} lines={3} label={t('loading')} />
      ) : (
        <>
          {!data.collecting && <NotCollecting />}
          {data.collecting && data.rows.length === 0 && <p className="text-footnote text-fg-muted">{t('marketing_rep_noCampaigns')}</p>}
          {data.rows.length > 0 && (
            <DataTable caption={t('marketing_rep_listTitle')}>
              <thead>
                <tr>
                  <Th>{t('marketing_rep_campaign')}</Th>
                  <Th numeric>{t('marketing_rep_visits')}</Th>
                  <Th numeric>{t('marketing_rep_signups')}</Th>
                  <Th numeric>{t('marketing_rep_firstOrders')}</Th>
                  <Th numeric>{t('marketing_rep_gmv30')}</Th>
                  <Th numeric>{t('marketing_rep_costPerFirst')}</Th>
                </tr>
              </thead>
              <tbody>
                {data.rows.map((row) => (
                  <tr key={row.id}>
                    <Th row>
                      <button type="button" onClick={() => onOpen(row.id)} aria-label={t('marketing_rep_openCampaign', { name: row.name })} className="cursor-pointer text-left font-bold text-brand underline-offset-2 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand">
                        {row.name}
                      </button>
                      <span className="block text-caption font-normal text-fg-muted">
                        {t(CHANNEL_LABEL[row.channel])} · {row.store ? row.store.name : t('marketing_campaign_ownStore')}
                      </span>
                    </Th>
                    <Td numeric>{n(row.visits)}</Td>
                    <Td numeric>{n(row.signups)}</Td>
                    <Td numeric>{n(row.first_orders)}</Td>
                    <Td numeric>
                      <Figure value={row.gmv_30d} kind="money" />
                    </Td>
                    <Td numeric>
                      <Figure value={row.cost_per_first_order} kind="money" reason={t('marketing_rep_costNone')} />
                    </Td>
                  </tr>
                ))}
              </tbody>
            </DataTable>
          )}
          <p className="text-caption text-fg-muted">{t('marketing_rep_moneyNote', { when: data.money_computed_at ? when(data.money_computed_at) : t('marketing_rep_never') })}</p>
        </>
      )}
    </Card>
  );
}

export function CampaignReportDialog({ id, onClose }: { id: number; onClose: () => void }) {
  const t = useT();
  const { range, setRange, problem, valid } = useReportRange();
  const report = useCampaignReport(id, range, valid);
  const data = report.data;
  return (
    <Dialog open title={data ? t('marketing_rep_oneTitle', { name: data.campaign.name }) : t('marketing_rep_oneLoading')} closeLabel={t('close')} onClose={onClose}>
      <div className={cx('flex flex-col gap-4', report.isPlaceholderData && 'opacity-60')} aria-busy={report.isPlaceholderData || undefined}>
        <RangeFields range={range} onChange={setRange} problem={problem} />
        {!valid ? null : report.isError ? (
          <InlineError title={t('marketing_loadError')} message={errorText(report.error, t)} retryLabel={t('retry')} retrying={report.isFetching} onRetry={() => void report.refetch()} />
        ) : !data ? (
          <CardSkeletons count={2} lines={3} label={t('loading')} />
        ) : (
          <OneReport data={data} />
        )}
      </div>
    </Dialog>
  );
}

function Totals({ totals, cost }: { totals: CampaignTotals; cost: string | null }) {
  const t = useT();
  return (
    <dl aria-label={t('marketing_rep_totals')} className="grid grid-cols-2 gap-2 sm:grid-cols-3">
      <Tile label={t('marketing_rep_visits')}>{n(totals.visits)}</Tile>
      <Tile label={t('marketing_rep_landingVisits')}>{n(totals.landing_visits)}</Tile>
      <Tile label={t('marketing_rep_signups')}>{n(totals.signups)}</Tile>
      <Tile label={t('marketing_rep_phoneVerified')}>{n(totals.phone_verified)}</Tile>
      <Tile label={t('marketing_rep_firstOrders')}>{n(totals.first_orders)}</Tile>
      <Tile label={t('marketing_rep_orders')}>{n(totals.orders)}</Tile>
      <Tile label={t('marketing_rep_gmv30')}>
        <Figure value={totals.gmv_30d} kind="money" />
      </Tile>
      <Tile label={t('marketing_rep_gmvAll')}>
        <Figure value={totals.gmv_all} kind="money" />
      </Tile>
      <Tile label={t('marketing_rep_commission30')}>
        <Figure value={totals.commission_30d} kind="money" />
      </Tile>
      <Tile label={t('marketing_rep_commissionAll')}>
        <Figure value={totals.commission_all} kind="money" />
      </Tile>
      <Tile label={t('marketing_rep_cost')}>{cost === null ? '—' : money(cost)}</Tile>
      <Tile label={t('marketing_rep_costPerFirst')} hint={totals.cost_per_first_order === null ? t('marketing_rep_costNone') : undefined}>
        <Figure value={totals.cost_per_first_order} kind="money" reason={t('marketing_rep_costNone')} />
      </Tile>
    </dl>
  );
}

function OneReport({ data }: { data: CampaignReportOne }) {
  const t = useT();
  const [series, setSeries] = useState<SeriesKey>('signups');
  const points: BarPoint[] = data.series.map((day) => ({
    key: day.date,
    short: day.date.slice(5),
    value: day[series],
    read: `${day.date}: ${t(SERIES_LABEL[series])} ${n(day[series])}`,
  }));
  const top = n(Math.max(0, ...points.map((point) => point.value)));

  if (!data.collecting) return <NotCollecting />;

  return (
    <div className="flex flex-col gap-4">
      <Totals totals={data.totals} cost={data.campaign.cost} />
      {data.totals.gmv_30d === null && <p className="text-caption text-fg-muted">{t('marketing_rep_moneyOff')}</p>}
      <p className="text-caption text-fg-muted">
        {t('marketing_rep_moneyNote', { when: data.money_computed_at ? when(data.money_computed_at) : t('marketing_rep_never') })} {t('marketing_rep_windowNote', { days: data.window_days })}
      </p>
      <ChipRow label={t('marketing_rep_series')}>
        {SERIES.map((key) => (
          <Chip key={key} on={series === key} onClick={() => setSeries(key)}>
            {t(SERIES_LABEL[key])}
          </Chip>
        ))}
      </ChipRow>
      {data.series.length === 0 ? (
        <p className="text-footnote text-fg-muted">{t('marketing_rep_noDays')}</p>
      ) : (
        <BarChart
          title={t('marketing_rep_dailyTitle', { series: t(SERIES_LABEL[series]) })}
          points={points}
          top={top}
          tableHeaders={[t('marketing_rep_date'), t(SERIES_LABEL[series])]}
          tableRows={data.series.map((day) => [day.date, n(day[series])])}
          unit="day"
        />
      )}
      {data.series.length > 0 && (
        <DataTable caption={t('marketing_rep_dailyTable')}>
          <thead>
            <tr>
              <Th>{t('marketing_rep_date')}</Th>
              <Th numeric>{t('marketing_rep_visits')}</Th>
              <Th numeric>{t('marketing_rep_signups')}</Th>
              <Th numeric>{t('marketing_rep_firstOrders')}</Th>
              <Th numeric>{t('marketing_rep_orders')}</Th>
              <Th numeric>{t('marketing_rep_dayGmv')}</Th>
              <Th numeric>{t('marketing_rep_dayCommission')}</Th>
            </tr>
          </thead>
          <tbody>
            {data.series.map((day) => (
              <tr key={day.date}>
                <Th row>{day.date}</Th>
                <Td numeric>{n(day.visits)}</Td>
                <Td numeric>{n(day.signups)}</Td>
                <Td numeric>{n(day.first_orders)}</Td>
                <Td numeric>{n(day.orders)}</Td>
                <Td numeric>{money(day.gmv)}</Td>
                <Td numeric>{money(day.commission)}</Td>
              </tr>
            ))}
          </tbody>
        </DataTable>
      )}
    </div>
  );
}
