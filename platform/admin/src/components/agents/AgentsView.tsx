'use client';

import { useSearchParams } from 'next/navigation';
import { useState } from 'react';
import { Plus, ShieldAlert } from 'lucide-react';
import { Button, EmptyState, Notice, PageHeader, Tabs } from '@rizqim/ui';
import { useAgentDisputes, useAgents, type AgentInvited } from '@/lib/api/agents';
import { when } from '@/lib/format';
import type { MapConfig } from '@/lib/map';
import { SEE_PAY } from '@/lib/nav';
import { useCan, useMe } from '../AuthProvider';
import { useT } from '../I18nProvider';
import { TabStrip } from '../TabStrip';
import { InviteLinkDialog } from '../team/InviteLinkDialog';
import { InviteAgentDialog } from './AgentDialogs';
import { AgentsPanel } from './AgentsPanel';
import { DisputesPanel } from './DisputesPanel';
import { PayPanel } from './PayPanel';
import { PlacesPanel } from './PlacesPanel';

const TABS = ['all', 'places', 'pay'] as const;
type Tab = (typeof TABS)[number];

// Agentlar (docs/AGENTS.md): who connects new places for RIZQIM, what they have sent to be checked, and what they are paid. Who only
// pays sees the pay alone; who does not see it has what the agents say of it in its place. What is open stands in the
// address, so on a phone "back" leaves a place for the list, and a place has a link of its own.
export function AgentsView({ tiles }: { tiles: MapConfig }) {
  const t = useT();
  const me = useMe();
  const { ready, can } = useCan();
  const on = me?.agents === true;
  const seesAgents = on && can('agents.view');
  const seesPay = on && can(...SEE_PAY);
  const agents = useAgents(seesAgents);
  const disputes = useAgentDisputes(seesAgents);
  const address = useSearchParams();
  const [notice, setNotice] = useState<string | null>(null);
  const [inviting, setInviting] = useState(false);
  const [invited, setInvited] = useState<AgentInvited | null>(null);

  if (!ready) return null;
  if (!seesAgents && !seesPay) {
    return (
      <>
        <PageHeader title={t('agents_title')} />
        <EmptyState icon={ShieldAlert} title={t('forbidden')} />
      </>
    );
  }

  const tabs = seesAgents ? TABS : (['pay'] as const);
  const tab: Tab = tabs.find((id) => id === address.get('tab')) ?? tabs[0];
  const canManage = can('agents.manage');
  const canPay = can('payouts.approve');
  const label: Record<Tab, string> = { all: t('agents_tab_all'), places: t('agents_tab_places'), pay: t(seesPay ? 'agents_tab_pay' : 'agents_tab_disputes') };
  const waiting: Record<Tab, number> = { all: 0, places: agents.data?.totals.waiting ?? 0, pay: disputes.data?.pages[0]?.open ?? 0 };
  const disputesPanel = seesAgents && <DisputesPanel disputes={disputes} canManage={canManage} canPay={canPay} onDone={setNotice} />;
  const invite = canManage && agents.data && (
    <Button icon={Plus} onClick={() => setInviting(true)}>
      {t('agents_invite')}
    </Button>
  );

  return (
    <>
      <PageHeader title={t('agents_title')} subtitle={t('agents_subtitle')} action={tab === 'all' && agents.data?.agents.length !== 0 && invite} />
      <Notice message={notice} />
      <TabStrip value={tab}>
        <Tabs
          idPrefix="agents"
          label={t('agents_tabs')}
          value={tab}
          onChange={(next) => {
            setNotice(null);
            window.history.replaceState(null, '', next === 'all' ? '/agents' : `/agents?tab=${next}`);
          }}
          tabs={tabs.map((id) => ({ id, label: waiting[id] > 0 ? t('agents_count', { label: label[id], count: waiting[id] }) : label[id] }))}
        />
      </TabStrip>
      <div role="tabpanel" id={`agents-panel-${tab}`} aria-labelledby={`agents-tab-${tab}`}>
        {tab === 'all' && <AgentsPanel agents={agents} canManage={canManage} canPay={canPay} invite={invite} onInvited={setInvited} onDone={setNotice} />}
        {tab === 'places' && <PlacesPanel canManage={canManage} tiles={tiles} onDone={setNotice} />}
        {tab === 'pay' &&
          (seesPay ? (
            <div className="flex flex-col gap-6">
              <PayPanel canPay={canPay} canManage={canManage && seesAgents} onDone={setNotice}>
                {disputesPanel}
              </PayPanel>
            </div>
          ) : (
            disputesPanel
          ))}
      </div>
      {inviting && agents.data && (
        <InviteAgentDialog
          areas={agents.data.areas}
          onClose={() => setInviting(false)}
          onDone={(answer) => {
            setInviting(false);
            setNotice(null);
            setInvited(answer);
          }}
        />
      )}
      {invited && (
        <InviteLinkDialog
          name={invited.agent.name}
          link={{ url: invited.invite_link, expires_at: invited.agent.invite_expires_at }}
          byHand={invited.sms_sent ? undefined : t('agents_linkByHand', { name: invited.agent.name })}
          warning={invited.store_staff ? t('agents_linkStoreStaff') : undefined}
          text={t(invited.sms_sent ? 'agents_linkSent' : 'agents_linkOnce', { name: invited.agent.name, time: when(invited.agent.invite_expires_at) })}
          onClose={() => setInvited(null)}
        />
      )}
    </>
  );
}
