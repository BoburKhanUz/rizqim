'use client';

import { Card, CardSkeletons, Field, fieldClass, formatMoney, formatNumber, InlineError } from '@rizqim/ui';
import { useState } from 'react';
import { CUSTOMER_MONTHS, useCustomersReport, type AcquisitionKind, type CustomersReport } from '@/lib/api/metrics';
import { errorText } from '@/lib/errors';
import { useT } from '../I18nProvider';
import { BarChart, type BarPoint } from './BarChart';
import { CollectingOff, ComputedNote, Maybe, NotComputed, pct } from './AnalyticsParts';
import { DataTable, Td, Th } from './DataTable';
import { decimal, monthLabel, monthShort, num } from './metricsModel';

const money = (value: string | number) => formatMoney(value, 'uz');
const count = (value: number) => formatNumber(value, 'uz');

// Mijozlar (T4, 15-qadam): RIZQIM's customers by month from the nightly customer rollup: counts and sums only, never a person.
// New = first delivered order that month; returning = ordered that month, first order earlier. Missing figures are "—".
export function CustomersPanel({ enabled }: { enabled: boolean }) {
  const t = useT();
  const [months, setMonths] = useState<number>(12);
  const report = useCustomersReport(months, enabled);
  const data = report.data;

  return (
    <>
      <div className="flex flex-wrap items-end justify-between gap-2">
        <p className="max-w-prose text-footnote text-fg-muted">{t('metrics_customersText')}</p>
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
      </div>
      {report.isError && !data ? (
        <InlineError title={t('metrics_customersLoadError')} message={errorText(report.error, t)} retryLabel={t('retry')} retrying={report.isFetching} onRetry={() => void report.refetch()} />
      ) : !data ? (
        <CardSkeletons count={4} lines={2} label={t('loading')} />
      ) : !data.collecting ? (
        <CollectingOff />
      ) : data.computed_at === null ? (
        <NotComputed />
      ) : (
        <CustomersBody data={data} />
      )}
    </>
  );
}

const ACQUISITION_LABEL: Record<AcquisitionKind, 'metrics_acq_organic' | 'metrics_acq_referral' | 'metrics_acq_campaign' | 'metrics_acq_store_link'> = {
  organic: 'metrics_acq_organic',
  referral: 'metrics_acq_referral',
  campaign: 'metrics_acq_campaign',
  store_link: 'metrics_acq_store_link',
};

function CustomersBody({ data }: { data: CustomersReport }) {
  const t = useT();
  const { totals } = data;
  const last = data.months.length - 1;
  const noLtv = t('metrics_ltvNone');
  const noReturn = t('metrics_returned30dNone');
  const label = (month: string, index: number) => (index === last ? `${monthLabel(month)} · ${t('metrics_partial')}` : monthLabel(month));

  const activePoints: BarPoint[] = data.months.map((row, index) => ({
    key: row.month,
    short: monthShort(row.month, index),
    value: row.active,
    partial: index === last,
    read: t('metrics_customersRead', { month: monthLabel(row.month), active: count(row.active), fresh: count(row.new), returning: count(row.returning) }),
  }));
  const repeatPoints: BarPoint[] = data.months.map((row, index) => ({
    key: row.month,
    short: monthShort(row.month, index),
    value: num(row.repeat_rate),
    partial: index === last,
    read: row.repeat_rate !== null ? t('metrics_repeatRead', { month: monthLabel(row.month), rate: decimal(row.repeat_rate) }) : t('metrics_repeatNone', { month: monthLabel(row.month) }),
  }));
  const histogramPoints: BarPoint[] = data.histogram.map((row) => ({ key: row.bucket, short: row.bucket, value: row.customers, read: t('metrics_bucketRead', { bucket: row.bucket, count: count(row.customers) }) }));
  const maxRate = Math.max(0, ...repeatPoints.map((point) => point.value));

  return (
    <>
      <ul aria-label={t('metrics_customersCards')} className="grid grid-cols-1 gap-3 min-[420px]:grid-cols-2 lg:grid-cols-3">
        <Stat label={t('metrics_customersTotal')} value={count(totals.customers)} />
        <Stat label={t('metrics_customersRepeat')} value={count(totals.repeat_customers)} note={t('metrics_customersRepeatHint')} />
        <Stat label={t('metrics_customersGmv')} value={money(totals.gmv)} />
        <Stat label={t('metrics_customersCommission')} value={money(totals.commission)} />
        <Stat label={t('metrics_ltvGmv')} value={<Maybe value={totals.ltv_gmv !== null ? money(totals.ltv_gmv) : null} hint={noLtv} />} note={totals.ltv_gmv === null ? noLtv : t('metrics_ltvHint')} brand />
        <Stat label={t('metrics_ltvCommission')} value={<Maybe value={totals.ltv_commission !== null ? money(totals.ltv_commission) : null} hint={noLtv} />} note={totals.ltv_commission === null ? noLtv : t('metrics_ltvHint')} />
      </ul>
      <ComputedNote computedAt={data.computed_at} />

      <BarChart
        title={t('metrics_activeCustomersTitle')}
        text={t('metrics_activeCustomersText')}
        points={activePoints}
        top={count(Math.max(0, ...activePoints.map((point) => point.value)))}
        tableHeaders={[t('metrics_colMonth'), t('metrics_colNew'), t('metrics_colReturning'), t('metrics_colActive'), t('metrics_colOrders'), t('metrics_colFrequency'), t('metrics_colGmv')]}
        tableRows={data.months.map((row, index) => [label(row.month, index), count(row.new), count(row.returning), count(row.active), count(row.orders), <Maybe key="f" value={row.frequency !== null ? decimal(row.frequency) : null} hint={t('metrics_noBase')} />, money(row.gmv)])}
      />

      <BarChart
        title={t('metrics_repeatTitle')}
        text={t('metrics_repeatText')}
        points={repeatPoints}
        top={data.months.every((row) => row.repeat_rate === null) ? '—' : `${decimal(maxRate.toFixed(1))}%`}
        tableHeaders={[t('metrics_colMonth'), t('metrics_colRepeatRate'), t('metrics_colReturned30d')]}
        tableRows={data.months.map((row, index) => [
          label(row.month, index),
          <Maybe key="r" value={row.repeat_rate !== null ? pct(row.repeat_rate) : null} hint={t('metrics_noBase')} />,
          <Maybe key="p" value={row.returned_30d !== null ? pct(row.returned_30d) : null} hint={noReturn} />,
        ])}
        footer={<p className="text-caption text-fg-muted">{t('metrics_returned30dNote')}</p>}
      />

      <div className="grid grid-cols-1 gap-4 lg:grid-cols-2">
        <BarChart
          title={t('metrics_histogramTitle')}
          text={t('metrics_histogramText')}
          points={histogramPoints}
          unit="bucket"
          top={count(Math.max(0, ...histogramPoints.map((point) => point.value)))}
          tableHeaders={[t('metrics_colBucket'), t('metrics_colCustomers')]}
          tableRows={data.histogram.map((row) => [row.bucket, count(row.customers)])}
        />
        <Card className="flex flex-col gap-3">
          <h2 className="text-headline font-bold text-fg">{t('metrics_storesPerCustomer')}</h2>
          <p className="max-w-prose text-footnote text-fg-muted">{t('metrics_storesPerCustomerText')}</p>
          <DataTable caption={t('metrics_storesPerCustomer')}>
            <thead>
              <tr>
                <Th>{t('metrics_colStores')}</Th>
                <Th numeric>{t('metrics_colCustomers')}</Th>
              </tr>
            </thead>
            <tbody>
              {data.stores_per_customer.map((row) => (
                <tr key={row.bucket}>
                  <Th row>{row.bucket}</Th>
                  <Td numeric>{count(row.customers)}</Td>
                </tr>
              ))}
            </tbody>
          </DataTable>
        </Card>
      </div>

      <div className="grid grid-cols-1 gap-4 lg:grid-cols-2">
        <Card className="flex flex-col gap-3">
          <h2 className="text-headline font-bold text-fg">{t('metrics_acquisitionTitle')}</h2>
          <p className="max-w-prose text-footnote text-fg-muted">{t('metrics_acquisitionText')}</p>
          <DataTable caption={t('metrics_acquisitionTitle')}>
            <thead>
              <tr>
                <Th>{t('metrics_colSource')}</Th>
                <Th numeric>{t('metrics_colCustomers')}</Th>
                <Th numeric>{t('metrics_colGmv')}</Th>
              </tr>
            </thead>
            <tbody>
              {data.acquisition.map((row) => (
                <tr key={row.kind}>
                  <Th row>{ACQUISITION_LABEL[row.kind] ? t(ACQUISITION_LABEL[row.kind]) : row.kind}</Th>
                  <Td numeric>{count(row.customers)}</Td>
                  <Td numeric>{money(row.gmv)}</Td>
                </tr>
              ))}
            </tbody>
          </DataTable>
        </Card>
        <Card className="flex flex-col gap-3">
          <h2 className="text-headline font-bold text-fg">{t('metrics_firstChannelTitle')}</h2>
          <p className="max-w-prose text-footnote text-fg-muted">{t('metrics_firstChannelText')}</p>
          <DataTable caption={t('metrics_firstChannelTitle')}>
            <thead>
              <tr>
                <Th>{t('metrics_colChannel')}</Th>
                <Th numeric>{t('metrics_colCustomers')}</Th>
              </tr>
            </thead>
            <tbody>
              {data.first_channel.map((row) => (
                <tr key={row.channel}>
                  <Th row>{row.label}</Th>
                  <Td numeric>{count(row.customers)}</Td>
                </tr>
              ))}
            </tbody>
          </DataTable>
        </Card>
      </div>
    </>
  );
}

function Stat({ label, value, note, brand = false }: { label: string; value: React.ReactNode; note?: string; brand?: boolean }) {
  return (
    <li>
      <Card className="flex h-full flex-col gap-1">
        <h3 className="text-footnote font-bold text-fg-muted">{label}</h3>
        <p className={brand ? 'text-title font-extrabold break-words text-brand' : 'text-title font-extrabold break-words text-fg'}>{value}</p>
        {note && <p className="text-caption text-fg-muted">{note}</p>}
      </Card>
    </li>
  );
}
