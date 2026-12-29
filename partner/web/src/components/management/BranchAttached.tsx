'use client';

import { useBranchAttached } from '@rizqim/staff';
import { useI18n } from '../I18nProvider';

// What a person reads before making a branch inactive: what stops, and what hangs on it
export function BranchAttached({ id }: { id: number }) {
  const { t } = useI18n();
  const { data } = useBranchAttached(id);
  const lines = data
    ? [
        ...(data.open_orders > 0 ? [t('branches_att_orders', { count: data.open_orders })] : []),
        ...(data.zones > 0 ? [t('branches_att_zones', { count: data.zones })] : []),
        ...(data.staff > 0 ? [t('branches_att_staff', { count: data.staff })] : []),
        ...(data.devices > 0 ? [t('branches_att_devices', { count: data.devices })] : []),
      ]
    : [];
  return (
    <div role="status" className="rounded-control bg-warning-soft px-3 py-2 text-footnote text-warning-soft-fg">
      <p className="font-bold">{t('branches_att_text')}</p>
      {lines.length > 0 && (
        <>
          <p className="mt-1">{t('branches_att_title')}</p>
          <ul className="list-disc pl-5">
            {lines.map((line) => (
              <li key={line}>{line}</li>
            ))}
          </ul>
        </>
      )}
    </div>
  );
}
