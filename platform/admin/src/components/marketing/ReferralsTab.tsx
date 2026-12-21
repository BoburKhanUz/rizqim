'use client';

import { Info, Users } from 'lucide-react';
import { Card, cx, CardSkeletons, EmptyState, InlineError, formatNumber } from '@rizqim/ui';
import { useReferralReport, type Reward } from '@/lib/api/marketing';
import { errorText } from '@/lib/errors';
import { when } from '@/lib/format';
import { useCan } from '../AuthProvider';
import { useT } from '../I18nProvider';
import { DataTable, Td, Th } from '../metrics/DataTable';
import { money } from './marketingModel';
import { RangeFields, Tile, useReportRange } from './ReportParts';

// "Do'st taklifi" (T4 step 17): how many friends were invited, what the bonuses cost and what was taken back (shown apart, never
// netted), and the people who invited the most. The phone is masked by the backend unless the member has pii.view (then a view is
// written to the audit log). This report and the campaign report overlap (a friend can open a campaign link too): never add them.

const n = (value: number) => formatNumber(value, 'uz');

export function ReferralsTab() {
  const t = useT();
  const { can } = useCan();
  const { range, setRange, problem, valid } = useReportRange();
  const report = useReferralReport(range, valid);
  const data = report.data;
  const line = (label: string, reward: Reward) => (
    <div className="flex flex-wrap items-baseline justify-between gap-2 py-2">
      <dt className="text-footnote text-fg">{label}</dt>
      <dd className="text-footnote font-bold text-fg tabular-nums">
        {money(reward.amount)} <span className="font-normal text-fg-muted">({t('marketing_rep_times', { count: reward.count })})</span>
      </dd>
    </div>
  );

  return (
    <div aria-busy={report.isPlaceholderData || undefined} className={cx('flex max-w-5xl flex-col gap-3', report.isPlaceholderData && 'opacity-60')}>
      <Card className="flex flex-col gap-3">
        <RangeFields range={range} onChange={setRange} problem={problem} />
        <p role="note" className="flex items-start gap-2 text-caption text-fg-muted">
          <Info aria-hidden="true" className="mt-0.5 size-4 shrink-0" />
          {t('marketing_ref_noSum')}
        </p>
      </Card>
      {!valid ? null : report.isError ? (
        <InlineError title={t('marketing_loadError')} message={errorText(report.error, t)} retryLabel={t('retry')} retrying={report.isFetching} onRetry={() => void report.refetch()} />
      ) : !data ? (
        <CardSkeletons count={3} lines={3} label={t('loading')} />
      ) : (
        <>
          <dl aria-label={t('marketing_ref_counts')} className="grid grid-cols-2 gap-2 sm:grid-cols-4">
            <Tile label={t('marketing_ref_referrers')}>{n(data.referrers)}</Tile>
            <Tile label={t('marketing_ref_signups')}>{n(data.referred_signups)}</Tile>
            <Tile label={t('marketing_ref_firstOrders')} hint={data.first_orders_computed_at ? t('marketing_ref_rollup', { when: when(data.first_orders_computed_at) }) : t('marketing_ref_live')}>
              {n(data.referred_first_orders)}
            </Tile>
            <Tile label={t('marketing_ref_gmv')}>{money(data.referred_gmv)}</Tile>
          </dl>

          <Card className="flex flex-col gap-1">
            <h2 className="text-headline font-bold text-fg">{t('marketing_ref_rewardsTitle')}</h2>
            <dl aria-label={t('marketing_ref_rewardsTitle')} className="divide-y divide-line">
              {line(t('marketing_ref_rewardsTotal'), data.rewards)}
              {line(t('marketing_ref_platformPaid'), data.rewards.platform_paid)}
              {line(t('marketing_ref_legacyPaid'), data.rewards.legacy_store_paid)}
              <div data-testid="ref-clawed-back">{line(t('marketing_ref_clawedBack'), data.rewards.clawed_back)}</div>
            </dl>
            <p className="text-caption text-fg-muted">{t('marketing_ref_clawedNote')}</p>
          </Card>

          <Card className="flex flex-col gap-2">
            <h2 className="text-headline font-bold text-fg">{t('marketing_ref_topTitle')}</h2>
            {data.top.length === 0 ? (
              <EmptyState icon={Users} title={t('marketing_ref_topEmpty')} />
            ) : (
              <DataTable caption={t('marketing_ref_topTitle')}>
                <thead>
                  <tr>
                    <Th>{t('marketing_ref_name')}</Th>
                    <Th>{t('marketing_ref_phone')}</Th>
                    <Th numeric>{t('marketing_ref_invited')}</Th>
                    <Th numeric>{t('marketing_ref_rewarded')}</Th>
                    <Th numeric>{t('marketing_ref_rewardAmount')}</Th>
                  </tr>
                </thead>
                <tbody>
                  {data.top.map((row) => (
                    <tr key={row.user_id}>
                      <Th row>{row.name ?? '—'}</Th>
                      <td className="border-b border-line px-2 py-2 whitespace-nowrap font-mono">{row.phone ?? '—'}</td>
                      <Td numeric>{n(row.invited)}</Td>
                      <Td numeric>{n(row.rewarded)}</Td>
                      <Td numeric>{money(row.reward_amount)}</Td>
                    </tr>
                  ))}
                </tbody>
              </DataTable>
            )}
            <p className="text-caption text-fg-muted">{can('pii.view') ? t('marketing_ref_phoneNoteFull') : t('marketing_ref_phoneNoteMasked')}</p>
          </Card>
        </>
      )}
    </div>
  );
}
