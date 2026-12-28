'use client';

import { useCallback, useState } from 'react';
import { Bike, Lock } from 'lucide-react';
import { CardSkeletons, EmptyState, InlineError, Notice, PageHeader, Tabs } from '@rizqim/ui';
import { useCourierApp, useMyPermissions } from '@rizqim/staff';
import type { MessageKey } from '@/i18n';
import { useT } from '../I18nProvider';
import { useOnline } from '../waiter/useOnline';
import { CashPanel } from './cash/CashPanel';
import { DeliveriesPanel } from './DeliveriesPanel';
import { IssuesPanel } from './IssuesPanel';
import { LiveCouriersPanel } from './LiveCouriersPanel';
import { SettingsPanel } from './SettingsPanel';
import { useDispatchNews } from './useDispatchNews';

// /couriers "Kuryerlar" (Phase 7, K1): what the store's staff do about its couriers. Shown only in a store that uses the
// courier app. Each part needs its own permission, as the server does: couriers and deliveries orders.assign_courier,
// issues orders.cancel, settings staff.manage; the couriers' money (K2) courier_cash.manage, without which nothing of it is shown
// or asked for.

type TabId = 'now' | 'money' | 'issues' | 'settings';
const TAB_PERMISSION: Record<TabId, string> = { now: 'orders.assign_courier', money: 'courier_cash.manage', issues: 'orders.cancel', settings: 'staff.manage' };
const TABS = Object.keys(TAB_PERMISSION) as TabId[];
const NO_PERMISSIONS: readonly string[] = [];

export function CouriersView() {
  const t = useT();
  const online = useOnline();
  const me = useMyPermissions();
  const permissions = me.data?.permissions ?? NO_PERMISSIONS;
  const app = useCourierApp(permissions);
  const [chosen, setChosen] = useState<TabId | null>(null);
  const [notice, setNotice] = useState<string | null>(null);
  const done = useCallback((message: string | null) => setNotice(message), []);
  useDispatchNews();

  const manageCash = permissions.includes(TAB_PERMISSION.money);
  const tabs = TABS.filter((id) => permissions.includes(TAB_PERMISSION[id]));
  const tab = chosen !== null && tabs.includes(chosen) ? chosen : tabs[0];
  const header = <PageHeader title={t('cour_nav')} subtitle={app.on ? t('cour_subtitle') : undefined} />;

  if (me.isError && !me.data) {
    return (
      <>
        {header}
        <InlineError title={t('loadErrorTitle')} message={t('loadErrorText')} retryLabel={t('retry')} retrying={me.isFetching} onRetry={() => void me.refetch()} />
      </>
    );
  }
  if (me.isPending || app.loading) {
    return (
      <>
        {header}
        <CardSkeletons count={3} lines={3} label={t('loading')} />
      </>
    );
  }
  if (tab === undefined) {
    return (
      <>
        {header}
        <EmptyState icon={Lock} title={t('mgmt_forbidden')} text={t('cour_forbiddenText')} />
      </>
    );
  }
  if (app.failed) {
    return (
      <>
        {header}
        <InlineError title={t('loadErrorTitle')} message={t('loadErrorText')} retryLabel={t('retry')} onRetry={app.retry} />
      </>
    );
  }
  if (!app.on) {
    return (
      <>
        {header}
        <EmptyState icon={Bike} title={t('cour_off')} text={t('cour_offText')} />
      </>
    );
  }

  return (
    <>
      {header}
      {!online && (
        <p role="status" className="mb-4 rounded-control bg-warning-soft px-3 py-2.5 text-footnote font-bold text-warning-soft-fg">
          {t('cour_offline')}
        </p>
      )}
      <Notice message={notice} />
      {tabs.length > 1 && (
        <Tabs
          tabs={tabs.map((id) => ({ id, label: t(`cour_tab_${id}` as MessageKey) }))}
          value={tab}
          onChange={(id) => {
            setNotice(null);
            setChosen(id);
          }}
          label={t('cour_tabs')}
          idPrefix="couriers"
        />
      )}
      <div {...(tabs.length > 1 ? { role: 'tabpanel', id: `couriers-panel-${tab}`, 'aria-labelledby': `couriers-tab-${tab}` } : {})} className="flex max-w-5xl flex-col gap-8">
        {tab === 'now' && (
          <>
            <LiveCouriersPanel onDone={done} />
            <DeliveriesPanel permissions={permissions} onDone={done} />
          </>
        )}
        {tab === 'money' && <CashPanel permissions={permissions} onDone={done} />}
        {tab === 'issues' && <IssuesPanel manageCash={manageCash} onDone={done} />}
        {tab === 'settings' && <SettingsPanel manageCash={manageCash} onDone={done} />}
      </div>
    </>
  );
}
