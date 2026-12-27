'use client';

import { MapPinned, ShieldAlert } from 'lucide-react';
import { Card, CardSkeletons, EmptyState, InlineError, PageHeader } from '@rizqim/ui';
import { useDemand } from '@/lib/api/demand';
import { errorText } from '@/lib/errors';
import { useCan } from '../AuthProvider';
import { useT } from '../I18nProvider';
import { DataTable, Td, Th } from '../metrics/DataTable';
import { StoresNav } from './StoresNav';

// Talab (wave X7): where customers wait for a store. A customer whose address nobody delivers to taps "Do'kon ochilsa
// xabar bering" in the Mini App; this lists the open requests by the region and district of their point, the biggest
// first, with the total and how many came in the last 30 days. Counts only: no customer and no point is shown.
export function DemandView() {
  const t = useT();
  const { ready, can } = useCan();
  const allowed = ready && can('stores.view');
  const demand = useDemand(allowed);

  if (ready && !allowed) {
    return (
      <>
        <PageHeader title={t('nav_stores')} />
        <EmptyState icon={ShieldAlert} title={t('forbidden')} />
      </>
    );
  }

  return (
    <>
      <PageHeader title={t('stores_demandTitle')} subtitle={t('stores_demandSubtitle')} />
      <StoresNav current="demand" />
      <div className="flex max-w-3xl flex-col gap-4">
        {demand.isError ? (
          <InlineError title={t('stores_demandLoadError')} message={errorText(demand.error, t)} retryLabel={t('retry')} retrying={demand.isFetching} onRetry={() => void demand.refetch()} />
        ) : !demand.data ? (
          <CardSkeletons count={2} lines={2} label={t('loading')} />
        ) : (
          <>
            <dl className="grid grid-cols-2 gap-3">
              <Card className="flex flex-col gap-1">
                <dt className="text-footnote text-fg-muted">{t('stores_demandTotal')}</dt>
                <dd className="text-title font-bold tabular-nums text-fg">{demand.data.total}</dd>
              </Card>
              <Card className="flex flex-col gap-1">
                <dt className="text-footnote text-fg-muted">{t('stores_demandRecent')}</dt>
                <dd className="text-title font-bold tabular-nums text-fg">{demand.data.last_30_days}</dd>
              </Card>
            </dl>
            {demand.data.rows.length === 0 ? (
              <EmptyState icon={MapPinned} title={t('stores_demandEmpty')} text={t('stores_demandEmptyText')} />
            ) : (
              <Card>
                <DataTable caption={t('stores_demandCaption')}>
                  <thead>
                    <tr>
                      <Th>{t('stores_demandRegion')}</Th>
                      <Th>{t('stores_demandDistrict')}</Th>
                      <Th numeric>{t('stores_demandOpen')}</Th>
                      <Th numeric>{t('stores_demandOpenRecent')}</Th>
                    </tr>
                  </thead>
                  <tbody>
                    {demand.data.rows.map((row) => (
                      <tr key={`${row.region ?? ''}|${row.district ?? ''}`}>
                        <Td>{row.region ?? t('stores_demandUnknown')}</Td>
                        <Td>{row.district ?? t('stores_demandUnknown')}</Td>
                        <Td numeric>{row.open}</Td>
                        <Td numeric>{row.last_30_days}</Td>
                      </tr>
                    ))}
                  </tbody>
                </DataTable>
              </Card>
            )}
          </>
        )}
      </div>
    </>
  );
}
