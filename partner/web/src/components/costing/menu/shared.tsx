'use client';

import { ShieldAlert } from 'lucide-react';
import { Card, cx, EmptyState, PageHeader } from '@rizqim/ui';
import { useI18n } from '../../I18nProvider';
import { useCan } from '../../management/access';

// What the margin table and the profit report share. Both show only with `costs.view` (or `costs.manage`, which the
// backend counts as reading too).

export const useCostsAccess = () => {
  const access = useCan();
  return { ready: access.ready, allowed: access.ready && (access.can('costs.view') || access.can('costs.manage')) };
};

export function CostsForbidden({ title }: { title: string }) {
  const { t } = useI18n();
  return (
    <>
      <PageHeader title={title} />
      <EmptyState icon={ShieldAlert} title={t('cr_forbidden')} text={t('cr_forbiddenText')} />
    </>
  );
}

export function Stat({ label, value, tone }: { label: string; value: string; tone?: 'danger' }) {
  return (
    <Card className="flex flex-col gap-1">
      <p className="text-footnote font-bold text-fg-muted">{label}</p>
      <p className={cx('text-display font-extrabold', tone === 'danger' ? 'text-danger-soft-fg' : 'text-fg')}>{value}</p>
    </Card>
  );
}
