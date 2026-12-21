'use client';

import { Suspense } from 'react';
import { useSearchParams } from 'next/navigation';
import { PageHeader } from '@rizqim/ui';
import { useI18n } from '@/components/I18nProvider';
import { StatementView } from '@/components/reports/StatementView';

// ?from=&to= is the period the print page came back from: the screen opens on it
function Statement() {
  const params = useSearchParams();
  return <StatementView initialRange={{ from: params.get('from') ?? undefined, to: params.get('to') ?? undefined }} />;
}

export default function Page() {
  const { t } = useI18n();
  return (
    <>
      <PageHeader title={t('st_title')} />
      <Suspense fallback={null}>
        <Statement />
      </Suspense>
    </>
  );
}
