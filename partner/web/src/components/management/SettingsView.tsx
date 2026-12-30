'use client';

import { useState } from 'react';
import { CardSkeletons, InlineError, PageHeader, Tabs } from '@rizqim/ui';
import { useStoreSettings } from '@rizqim/staff';
import { useI18n } from '../I18nProvider';
import { useCan } from './access';
import { DevicesPanel } from './DevicesPanel';
import { errorText } from './errors';
import { ServiceFeesForm } from './ServiceFeesForm';
import { StoreSettingsForm } from './StoreSettingsForm';

type Tab = 'store' | 'fees' | 'devices';

// The store's settings in three tabs: the store (name, timezone, how it takes orders, payment methods), the service charge and
// place fee, and the terminals. Each tab shows when the person's permissions open it (settings.manage, devices.view).
export function SettingsView() {
  const { t } = useI18n();
  const access = useCan();
  const tabs: Tab[] = [];
  if (!access.ready || access.can('settings.manage')) tabs.push('store', 'fees');
  if (!access.ready || access.can('devices.view')) tabs.push('devices');
  const [tab, setTab] = useState<Tab>('store');
  const current = tabs.includes(tab) ? tab : (tabs[0] ?? 'store');

  return (
    <>
      <PageHeader title={t('nav_settings')} subtitle={t('settings_subtitle')} />
      <Tabs tabs={tabs.map((id) => ({ id, label: t(`settings_tab_${id}`) }))} value={current} onChange={setTab} label={t('nav_settings')} idPrefix="settings" />
      <div role="tabpanel" id={`settings-panel-${current}`} aria-labelledby={`settings-tab-${current}`} className="max-w-4xl">
        {current === 'store' && <StoreTab />}
        {current === 'fees' && <ServiceFeesForm />}
        {current === 'devices' && <DevicesPanel />}
      </div>
    </>
  );
}

function StoreTab() {
  const { t } = useI18n();
  const settings = useStoreSettings();
  if (settings.isPending) return <CardSkeletons count={3} lines={3} label={t('loading')} />;
  if (settings.isError || !settings.data) {
    return (
      <InlineError
        title={t('loadErrorTitle')}
        message={settings.isError ? errorText(settings.error, t) : t('mgmt_notFound')}
        retryLabel={t('retry')}
        retrying={settings.isFetching}
        onRetry={() => void settings.refetch()}
      />
    );
  }
  return <StoreSettingsForm settings={settings.data} />;
}

