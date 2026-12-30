'use client';

import { useState } from 'react';
import { ShieldAlert } from 'lucide-react';
import { EmptyState, Notice, PageHeader, Tabs } from '@rizqim/ui';
import type { MapConfig } from '@/lib/map';
import { SEE_PAY } from '@/lib/nav';
import { useCan, useMe } from '../AuthProvider';
import { useT } from '../I18nProvider';
import { TabStrip } from '../TabStrip';
import { CouriersPanel } from './CouriersPanel';
import { DELIVERY_TABS, type DeliveryTab } from './deliveryModel';
import { PayoutsPanel } from './PayoutsPanel';
import { TodayPanel } from './TodayPanel';
import { ZonesPanel } from './ZonesPanel';

export interface DeliveryInitial {
  tab: DeliveryTab | null;
  list: number | null;
}

// Yetkazish (PHASE8 2D): RIZQIM's own couriers. While they are switched off (FLEET_ENABLED) only what is still owed to them is
// left here, the tab To'lovlar. Every change asks for a fresh 2FA code (the shell) and is in the audit log.
export function DeliveryView({ initial, tiles }: { initial: DeliveryInitial; tiles: MapConfig }) {
  const t = useT();
  const me = useMe();
  const { ready, can } = useCan();
  const [chosen, setChosen] = useState<DeliveryTab | null>(initial.tab);
  const [notice, setNotice] = useState<string | null>(null);

  if (!ready) return null;
  const all = me?.delivery === 'all' && can('delivery.view');
  const open = DELIVERY_TABS.filter((id) => (id === 'payouts' ? me?.delivery !== undefined && can(...SEE_PAY) : all));
  const tab = open.find((id) => id === chosen) ?? open[0];
  if (tab === undefined) {
    return (
      <>
        <PageHeader title={t('delivery_title')} />
        <EmptyState icon={ShieldAlert} title={t('forbidden')} />
      </>
    );
  }

  const choose = (next: DeliveryTab) => {
    setChosen(next);
    setNotice(null);
    window.history.replaceState(null, '', `/delivery?tab=${next}`);
  };
  const canManage = can('couriers.manage');

  return (
    <>
      <PageHeader title={t('delivery_title')} subtitle={t('delivery_subtitle')} />
      <Notice message={notice} />
      <TabStrip value={tab}>
        <Tabs idPrefix="delivery" label={t('delivery_tabs')} value={tab} onChange={choose} tabs={open.map((id) => ({ id, label: t(`delivery_tab_${id}`) }))} />
      </TabStrip>
      <div role="tabpanel" id={`delivery-panel-${tab}`} aria-labelledby={`delivery-tab-${tab}`}>
        {tab === 'today' && <TodayPanel />}
        {tab === 'couriers' && <CouriersPanel canManage={canManage} onDone={setNotice} />}
        {tab === 'payouts' && <PayoutsPanel canPay={can('payouts.approve')} initialList={initial.list} onDone={setNotice} />}
        {tab === 'zones' && <ZonesPanel canManage={canManage} tiles={tiles} onDone={setNotice} />}
      </div>
    </>
  );
}
