'use client';

import { useState } from 'react';
import { Card, CardSkeletons, EmptyState, Field, fieldClass, formatMoney, formatNumber, InlineError } from '@rizqim/ui';
import { Table2 } from 'lucide-react';
import { COHORT_SEGMENTS, CUSTOMER_MONTHS, useCohortsReport, type CohortRow, type CohortSegment, type CohortsReport } from '@/lib/api/metrics';
import { errorText } from '@/lib/errors';
import { ExportButton } from '../ExportButton';
import { useT } from '../I18nProvider';
import { CampaignSelect, CollectingOff, ComputedNote, NotComputed, pct } from './AnalyticsParts';
import { DataTable, Td, Th } from './DataTable';
import { monthLabel, num } from './metricsModel';

type Measure = 'retention' | 'ltv_gmv' | 'ltv_commission';
const MEASURES: readonly Measure[] = ['retention', 'ltv_gmv', 'ltv_commission'];

// Kogorta (T4, 15-qadam): customers grouped by the month of their first delivered order; row = cohort, column k = k months later.
// Retention (share who ordered again that month) and LTV (GMV / commission so far ÷ cohort size) as shaded cells. A month that
// has not started is "—". A segment narrows by how the customer came (organic, referral, campaign, store link).
export function CohortPanel({ enabled }: { enabled: boolean }) {
  const t = useT();
  const [months, setMonths] = useState<number>(12);
  const [segment, setSegment] = useState<CohortSegment>('all');
  const [campaign, setCampaign] = useState('');
  const [measure, setMeasure] = useState<Measure>('retention');
  const campaignId = campaign !== '' && Number.isInteger(Number(campaign)) && Number(campaign) > 0 ? Number(campaign) : null;
  const needCampaign = segment === 'campaign' && campaignId === null;
  const query = { months, segment, campaign_id: segment === 'campaign' ? campaignId : null };
  const report = useCohortsReport(query, enabled && !needCampaign);
  const data = needCampaign ? undefined : report.data;

  return (
    <>
      <div className="flex flex-wrap items-end justify-between gap-3">
        <div className="flex flex-wrap items-end gap-2">
          <Field label={t('metrics_period')} className="w-32">
            {(control) => (
              <select {...control} className={fieldClass} value={months} onChange={(event) => setMonths(Number(event.target.value))}>
                {CUSTOMER_MONTHS.map((value) => (
                  <option key={value} value={value}>
                    {t('metrics_periodMonths', { count: value })}
                  </option>
                ))}
              </select>
            )}
          </Field>
          <Field label={t('metrics_segment')} className="w-full sm:w-52">
            {(control) => (
              <select {...control} className={fieldClass} value={segment} onChange={(event) => setSegment(event.target.value as CohortSegment)}>
                {COHORT_SEGMENTS.map((value) => (
                  <option key={value} value={value}>
                    {t(`metrics_segment_${value}`)}
                  </option>
                ))}
              </select>
            )}
          </Field>
          {segment === 'campaign' && <CampaignSelect value={campaign} onChange={setCampaign} enabled={enabled} label={t('metrics_campaign')} minId={1} extra={[{ value: '', label: t('metrics_campaignPick') }]} />}
          <Field label={t('metrics_measure')} className="w-full sm:w-48">
            {(control) => (
              <select {...control} className={fieldClass} value={measure} onChange={(event) => setMeasure(event.target.value as Measure)}>
                {MEASURES.map((value) => (
                  <option key={value} value={value}>
                    {t(`metrics_measure_${value}`)}
                  </option>
                ))}
              </select>
            )}
          </Field>
        </div>
        {!needCampaign && <ExportButton key={`${months}-${segment}-${campaignId}`} list="cohorts" query={{ months, segment, campaign_id: segment === 'campaign' ? campaignId : null }} />}
      </div>
      <p className="max-w-prose text-footnote text-fg-muted">{t('metrics_cohortText')}</p>

      {needCampaign ? (
        <Card>
          <EmptyState icon={Table2} title={t('metrics_campaignPick')} text={t('metrics_campaignPickText')} />
        </Card>
      ) : report.isError && !data ? (
        <InlineError title={t('metrics_cohortLoadError')} message={errorText(report.error, t)} retryLabel={t('retry')} retrying={report.isFetching} onRetry={() => void report.refetch()} />
      ) : !data ? (
        <CardSkeletons count={2} lines={4} label={t('loading')} />
      ) : !data.collecting ? (
        <CollectingOff />
      ) : data.computed_at === null ? (
        <NotComputed />
      ) : (
        <CohortTable data={data} measure={measure} />
      )}
    </>
  );
}

const cell = (row: CohortRow, measure: Measure): (string | null)[] => row[measure];

// The shade only scales the cell against the table's largest value; the printed figure is the server's own
function shade(value: string | null, max: number): React.CSSProperties | undefined {
  if (value === null || max <= 0) return undefined;
  const alpha = Math.round(Math.min(1, num(value) / max) * 55);
  return alpha > 0 ? { backgroundColor: `color-mix(in srgb, var(--color-brand) ${alpha}%, transparent)` } : undefined;
}

function CohortTable({ data, measure }: { data: CohortsReport; measure: Measure }) {
  const t = useT();
  if (data.cohorts.length === 0) {
    return (
      <Card>
        <EmptyState icon={Table2} title={t('metrics_cohortEmpty')} text={t('metrics_cohortEmptyText')} />
      </Card>
    );
  }
  const columns = Math.max(...data.cohorts.map((row) => cell(row, measure).length));
  const max = measure === 'retention' ? 100 : Math.max(0, ...data.cohorts.flatMap((row) => cell(row, measure).map((value) => num(value))));
  const show = (value: string | null) => (value === null ? '—' : measure === 'retention' ? pct(value) : formatMoney(value, 'uz'));

  return (
    <Card className="flex flex-col gap-3" aria-label={t('metrics_cohortTitle')}>
      <div className="flex flex-col gap-0.5">
        <h2 className="text-headline font-bold text-fg">{t(`metrics_measure_${measure}`)}</h2>
        {data.campaign && <p className="text-footnote text-fg-muted">{t('metrics_cohortCampaign', { name: data.campaign.name })}</p>}
        <p className="text-caption text-fg-muted">{t('metrics_cohortLegend')}</p>
      </div>
      <DataTable caption={t(`metrics_measure_${measure}`)}>
        <thead>
          <tr>
            <Th>{t('metrics_colCohort')}</Th>
            <Th numeric>{t('metrics_colCustomers')}</Th>
            {Array.from({ length: columns }, (_, k) => (
              <Th key={k} numeric>
                {t('metrics_colOffset', { n: k })}
              </Th>
            ))}
          </tr>
        </thead>
        <tbody>
          {data.cohorts.map((row) => (
            <tr key={row.cohort}>
              <Th row>{monthLabel(row.cohort)}</Th>
              <Td numeric>{formatNumber(row.customers, 'uz')}</Td>
              {Array.from({ length: columns }, (_, k) => {
                const value = cell(row, measure)[k] ?? null;
                return (
                  <td key={k} style={shade(value, max)} title={value === null ? t('metrics_cohortNotStarted') : undefined} className="border-b border-line px-2 py-2 text-right whitespace-nowrap tabular-nums">
                    {show(value)}
                  </td>
                );
              })}
            </tr>
          ))}
        </tbody>
      </DataTable>
      <ComputedNote computedAt={data.computed_at} />
    </Card>
  );
}

