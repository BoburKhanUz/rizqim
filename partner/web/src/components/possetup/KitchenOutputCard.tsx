'use client';

import { TriangleAlert } from 'lucide-react';
import { Card, Pill } from '@rizqim/ui';
import { useBranchPosSettings, type StationOutput } from '@rizqim/staff';
import { useI18n } from '../I18nProvider';

// Where each station hears of an order: the kitchen screen, the printer and the till that prints the waiters' and online orders'
// tickets on it. A station with neither is told of nothing: the owner is warned here, the cashier at the till (POS_SPEC 2.11).
// An older server does not say it: nothing is shown.
export function KitchenOutputCard({ branchId }: { branchId: number }) {
  const { t } = useI18n();
  const settings = useBranchPosSettings(branchId);
  const stations = settings.data?.kitchen_output?.stations ?? [];
  if (stations.length === 0) return null;

  const paper = (row: StationOutput) => row.printer !== null && row.till !== null;
  const line = (row: StationOutput) =>
    [
      row.screen ? t('pos_output_screen') : null,
      paper(row) ? t('pos_output_paper', { printer: row.printer ?? '', till: row.till?.name ?? t('pos_output_someTill') }) : null,
      row.printer !== null && row.till === null ? t('pos_output_noTill', { printer: row.printer }) : null,
      !row.screen && row.printer === null ? t('pos_output_none') : null,
    ]
      .filter(Boolean)
      .join(' ');

  return (
    <Card className="flex flex-col gap-3">
      <div>
        <h2 className="text-headline font-bold text-fg">{t('pos_output_title')}</h2>
        <p className="text-footnote text-fg-muted">{t('pos_output_intro')}</p>
      </div>
      <ul className="flex flex-col gap-2">
        {stations.map((row) => (
          <li key={row.station_id ?? 0} className="flex flex-wrap items-center gap-2 text-body text-fg">
            <span className="font-bold">{row.name ?? t('pos_output_general')}</span>
            {!row.screen && !paper(row) && (
              <Pill tone="warning" icon={TriangleAlert}>
                {t('pos_output_warn')}
              </Pill>
            )}
            <span className="text-fg-muted">{line(row)}</span>
          </li>
        ))}
      </ul>
    </Card>
  );
}
