'use client';

import { useSearchParams } from 'next/navigation';
import { useState } from 'react';
import { Plus, ShieldAlert } from 'lucide-react';
import { Button, EmptyState, Notice, PageHeader, Tabs } from '@rizqim/ui';
import { useAgents, type AgentInvited } from '@/lib/api/agents';
import { when } from '@/lib/format';
import type { MapConfig } from '@/lib/map';
import { useCan, useMe } from '../AuthProvider';
import { useT } from '../I18nProvider';
import { TabStrip } from '../TabStrip';
import { InviteLinkDialog } from '../team/InviteLinkDialog';
import { InviteAgentDialog } from './AgentDialogs';
import { AgentsPanel } from './AgentsPanel';
import { PlacesPanel } from './PlacesPanel';

const TABS = ['all', 'places'] as const;
type Tab = (typeof TABS)[number];

// Agentlar (docs/AGENTS.md): who connects new places for RIZQIM, and what they have sent to be checked. What is open stands in the
// address, so on a phone "back" leaves a place for the list, and a place has a link of its own.
export function AgentsView({ tiles }: { tiles: MapConfig }) {
  const t = useT();
  const me = useMe();
  const { ready, can } = useCan();
  const allowed = me?.agents === true && can('agents.view');
  const agents = useAgents(allowed);
  const address = useSearchParams();
  const [notice, setNotice] = useState<string | null>(null);
  const [inviting, setInviting] = useState(false);
  const [invited, setInvited] = useState<AgentInvited | null>(null);

  if (!ready) return null;
  if (!allowed) {
    return (
      <>
        <PageHeader title={t('agents_title')} />
        <EmptyState icon={ShieldAlert} title={t('forbidden')} />
      </>
    );
  }

  const tab: Tab = address.get('tab') === 'places' ? 'places' : 'all';
  const canManage = can('agents.manage');
  const waiting = agents.data?.totals.waiting ?? 0;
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
            window.history.replaceState(null, '', next === 'all' ? '/agents' : '/agents?tab=places');
          }}
          tabs={TABS.map((id) => ({ id, label: id === 'places' && waiting > 0 ? t('agents_count', { label: t('agents_tab_places'), count: waiting }) : t(`agents_tab_${id}`) }))}
        />
      </TabStrip>
      <div role="tabpanel" id={`agents-panel-${tab}`} aria-labelledby={`agents-tab-${tab}`}>
        {tab === 'all' ? <AgentsPanel agents={agents} canManage={canManage} invite={invite} onInvited={setInvited} onDone={setNotice} /> : <PlacesPanel canManage={canManage} tiles={tiles} onDone={setNotice} />}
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
