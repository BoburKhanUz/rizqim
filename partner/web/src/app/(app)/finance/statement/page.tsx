'use client';

import { PageHeader } from '@rizqim/ui';
import { useI18n } from '@/components/I18nProvider';
import { StatementView } from '@/components/reports/StatementView';

export default function Page() {
  const { t } = useI18n();
  return (
    <>
      <PageHeader title={t('st_title')} />
      <StatementView />
    </>
  );
}
