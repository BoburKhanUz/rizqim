'use client';

import { PageHeader } from '@rizqim/ui';
import { useI18n } from '@/components/I18nProvider';
import { StoreLinkView } from '@/components/marketing/StoreLinkView';

export default function Page() {
  const { t } = useI18n();
  return (
    <>
      <PageHeader title={t('mk_title')} />
      <StoreLinkView />
    </>
  );
}
