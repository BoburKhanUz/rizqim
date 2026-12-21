'use client';

import { BarChart3, Info } from 'lucide-react';
import { useEffect, useState } from 'react';
import { Card, EmptyState, Field, fieldClass, formatTime, InlineError } from '@rizqim/ui';
import { useCampaigns, DEFAULT_CAMPAIGN_FILTERS } from '@/lib/api/marketing';
import { errorText } from '@/lib/errors';
import { useCan } from '../AuthProvider';
import { useT } from '../I18nProvider';
import { decimal } from './metricsModel';

// The pieces the three T4 tabs (Mijozlar, Kogorta, Voronka) share.

// "4.2" → "4,2%"; null is "not counted / not available", never 0
export const pct = (value: string | null | undefined): string => (value === null || value === undefined ? '—' : `${decimal(value)}%`);

// A figure that may be missing: "—" with the reason as a hint
export function Maybe({ value, hint }: { value: string | null; hint: string }) {
  return value === null ? (
    <span title={hint}>
      <span aria-hidden="true">—</span>
      <span className="sr-only">{hint}</span>
    </span>
  ) : (
    <>{value}</>
  );
}

// `collecting: false`: the statistics are switched off until the privacy policy is in force; calm, never an error, never zeros
export function CollectingOff() {
  const t = useT();
  return (
    <Card>
      <EmptyState icon={BarChart3} title={t('metrics_collectingOff')} text={t('metrics_collectingOffText')} />
    </Card>
  );
}

// Switched on, but the nightly count has not run yet: there is nothing to show (not zeros)
export function NotComputed() {
  const t = useT();
  return (
    <Card>
      <EmptyState icon={BarChart3} title={t('metrics_notComputedTitle')} text={t('metrics_notComputed')} />
    </Card>
  );
}

// "Hali hisoblanmagan" until the first nightly count; otherwise when it was last counted
export function ComputedNote({ computedAt }: { computedAt: string | null }) {
  const t = useT();
  return (
    <p className="flex items-start gap-1.5 px-1 text-caption text-fg-muted">
      <Info aria-hidden="true" className="mt-0.5 size-3.5 shrink-0" />
      {computedAt ? t('metrics_computedAt', { time: formatTime(new Date(computedAt)) }) : t('metrics_notComputed')}
    </p>
  );
}

// The campaign picker: a search box and the list of campaigns (marketing.view). The list is paged (30), so "Yana bor — qidiring"
// says that more exist than shown. Without marketing.view the list is not asked for: a plain number box instead.
export function CampaignSelect({
  value,
  onChange,
  enabled,
  extra,
  label,
  minId,
}: {
  // '' = not chosen / all; a campaign id as text
  value: string;
  onChange: (value: string) => void;
  enabled: boolean;
  // Options before the campaigns, e.g. "all" and "without a campaign"
  extra: readonly { value: string; label: string }[];
  label: string;
  // The smallest id the number box takes: 0 where 0 means "without a campaign", else 1
  minId: 0 | 1;
}) {
  const t = useT();
  const { can } = useCan();
  const listed = can('marketing.view');
  const [typed, setTyped] = useState('');
  const [search, setSearch] = useState('');
  useEffect(() => {
    const timer = setTimeout(() => setSearch(typed.trim()), 300);
    return () => clearTimeout(timer);
  }, [typed]);
  const campaigns = useCampaigns({ ...DEFAULT_CAMPAIGN_FILTERS, q: search }, enabled && listed);

  if (!listed || (campaigns.isError && !campaigns.data)) {
    return (
      <div className="flex flex-col gap-1.5">
        {listed && <InlineError title={t('metrics_campaignListError')} message={errorText(campaigns.error, t)} retryLabel={t('retry')} retrying={campaigns.isFetching} onRetry={() => void campaigns.refetch()} />}
        <Field label={t('metrics_campaignId')} hint={listed ? undefined : t('metrics_campaignNoRight')} className="w-full sm:w-64">
          {(control) => (
            <input
              {...control}
              type="text"
              inputMode="numeric"
              pattern="[0-9]*"
              className={fieldClass}
              value={value}
              onChange={(event) => {
                const next = event.target.value.replace(/\D/g, '');
                onChange(next !== '' && Number(next) < minId ? '' : next);
              }}
            />
          )}
        </Field>
        <p className="text-caption text-fg-muted">{minId === 0 ? t('metrics_campaignIdHintNone') : t('metrics_campaignIdHintCohort')}</p>
      </div>
    );
  }

  const rows = campaigns.data?.data ?? [];
  const known = value !== '' && !extra.some((option) => option.value === value) && !rows.some((campaign) => String(campaign.id) === value);
  return (
    <div className="flex flex-wrap items-end gap-2">
      <Field label={t('metrics_campaignSearch')} className="w-full sm:w-48">
        {(control) => <input {...control} type="search" className={fieldClass} value={typed} onChange={(event) => setTyped(event.target.value)} />}
      </Field>
      <Field label={label} hint={(campaigns.data?.last_page ?? 1) > 1 ? t('metrics_campaignMore') : undefined} className="w-full sm:w-64">
        {(control) => (
          <select {...control} className={fieldClass} value={value} onChange={(event) => onChange(event.target.value)}>
            {extra.map((option) => (
              <option key={option.value} value={option.value}>
                {option.label}
              </option>
            ))}
            {known && <option value={value}>{`#${value}`}</option>}
            {rows.map((campaign) => (
              <option key={campaign.id} value={String(campaign.id)}>
                {campaign.name} ({campaign.code})
              </option>
            ))}
          </select>
        )}
      </Field>
    </div>
  );
}
