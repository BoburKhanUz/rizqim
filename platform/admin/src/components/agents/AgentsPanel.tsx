'use client';

import { useState, type ReactNode } from 'react';
import { ChevronRight, MapPinned } from 'lucide-react';
import { Button, Card, cx, Dialog, EmptyState, FormError, Pill } from '@rizqim/ui';
import { useBlockAgent, useInviteAgain, useUnblockAgent, type Agent, type AgentInvited, type useAgents } from '@/lib/api/agents';
import { errorText, fieldError } from '@/lib/errors';
import { when } from '@/lib/format';
import { LoadState } from '../delivery/LoadState';
import { uzs } from '../finance/financeModel';
import { ReasonDialog, Row } from '../finance/ReasonDialog';
import { useT } from '../I18nProvider';
import { MovePlacesDialog } from './AgentDialogs';
import { AGENT_TONE } from './agentsModel';
import { ContractDialog } from './ContractDialog';
import { MonthDialog } from './MonthDialog';
import { Phone } from './Phone';

// One grid for the head, the rows and the sum; on a phone a row is a card of its own: each number says what it is
const COLUMNS = 'md:grid md:grid-cols-[minmax(0,1.5fr)_minmax(0,1.2fr)_repeat(4,minmax(0,0.8fr))_minmax(0,1.1fr)_9.5rem_1.25rem] md:items-center md:gap-3';
// Nothing earned, or nothing set yet: no number
const paid = (sum: string | number): string => (Number(sum) === 0 ? '—' : uzs(sum));
const NUMBERS = [
  ['opened_this_month', 'agents_colMonth'],
  ['all', 'agents_colAll'],
  ['in_progress', 'agents_colProgress'],
  ['open', 'agents_colOpen'],
] as const;

// Umumiy: what the agents have brought together, then each of them. A press opens the agent: phone, dates and what can be done
export function AgentsPanel({ agents, canManage, canPay, invite, onInvited, onDone }: { agents: ReturnType<typeof useAgents>; canManage: boolean; canPay: boolean; invite: ReactNode; onInvited: (answer: AgentInvited) => void; onDone: (message: string) => void }) {
  const t = useT();
  const [open, setOpen] = useState<number | null>(null);
  if (!agents.data) return <LoadState query={agents} />;
  const { agents: rows, totals } = agents.data;
  if (rows.length === 0) return <EmptyState icon={MapPinned} title={t('agents_empty')} text={t('agents_emptyText')} action={invite} />;

  const sum = (key: keyof Agent['places']) => rows.reduce((total, row) => total + row.places[key], 0);
  const shown = rows.find((row) => row.id === open);
  const stats = [
    [t('agents_openPlaces'), sum('open'), t('agents_openPlacesNote', { count: sum('opened_this_month') })],
    [t('agents_inProgress'), sum('in_progress'), t('agents_inProgressNote', { count: totals.waiting })],
    [t('agents_working'), totals.active, t('agents_workingNote', { count: totals.invited })],
  ] as const;

  return (
    <div className="flex flex-col gap-4">
      <ul className="grid grid-cols-2 gap-3 md:grid-cols-3">
        {stats.map(([label, value, note], index) => (
          <li key={label} className={cx(index === 2 && 'max-md:col-span-2')}>
            <Card className="flex h-full flex-col gap-1">
              <h2 className="text-footnote font-bold text-fg-muted">{label}</h2>
              <p className="text-title font-extrabold text-fg">{value}</p>
              <p className="text-caption text-fg-muted">{note}</p>
            </Card>
          </li>
        ))}
      </ul>

      <Card padded={false} className="overflow-hidden">
        <div aria-hidden="true" className={cx(COLUMNS, 'hidden border-b border-line bg-surface-2 px-4 py-3 text-footnote font-bold text-fg-muted')}>
          <span>{t('agents_colName')}</span>
          <span>{t('agents_colArea')}</span>
          {NUMBERS.map(([key, label]) => (
            <span key={key} className="text-right">
              {t(label)}
            </span>
          ))}
          <span className="text-right">{t('agents_colPay')}</span>
          <span className="pl-4">{t('agents_colState')}</span>
        </div>
        <ul aria-label={t('agents_list')} className="divide-y divide-line">
          {rows.map((row) => (
            <li key={row.id}>
              <button type="button" onClick={() => setOpen(row.id)} className={cx(COLUMNS, 'relative flex min-h-14 w-full flex-col gap-1.5 px-4 py-3 text-left hover:bg-surface-2 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-brand')}>
                <span className="text-body font-bold text-fg [overflow-wrap:anywhere] max-md:pr-32">{row.name}</span>
                <span className="text-footnote text-fg-muted [overflow-wrap:anywhere] md:text-body md:text-fg">{row.area}</span>
                <span className="grid grid-cols-2 gap-x-6 gap-y-1 max-md:w-full max-md:pr-6 md:contents">
                  {NUMBERS.map(([key, label]) => (
                    <span key={key} className="flex items-baseline justify-between gap-2 text-footnote md:block md:text-right md:text-body">
                      <span className="text-fg-muted md:sr-only">{t(label)}</span> <span className="font-bold tabular-nums text-fg md:font-normal">{row.places[key]}</span>
                    </span>
                  ))}
                  <span className="flex items-baseline justify-between gap-2 text-footnote max-md:col-span-2 md:block md:text-right md:text-body">
                    <span className="text-fg-muted md:sr-only">{t('agents_colPay')}</span> <span className="font-bold tabular-nums text-fg md:font-normal">{paid(row.pay_this_month)}</span>
                  </span>
                </span>
                <span className="max-md:absolute max-md:right-4 max-md:top-3 md:pl-4">
                  <Pill tone={AGENT_TONE[row.state]}>{row.state_label}</Pill>
                </span>
                <ChevronRight aria-hidden="true" className="size-5 shrink-0 text-fg-muted max-md:absolute max-md:bottom-4 max-md:right-2" />
              </button>
            </li>
          ))}
        </ul>
        {rows.length > 1 && (
          <div className={cx(COLUMNS, 'hidden border-t border-line bg-surface-2 px-4 py-3 text-body font-bold text-fg')}>
            <span className="col-span-2">{t('agents_total')}</span>
            {NUMBERS.map(([key]) => (
              <span key={key} className="text-right tabular-nums">
                {sum(key)}
              </span>
            ))}
            <span className="text-right tabular-nums">{paid(rows.reduce((total, row) => total + Number(row.pay_this_month), 0))}</span>
          </div>
        )}
      </Card>

      {shown && (
        <AgentDialog
          key={shown.id}
          agent={shown}
          canManage={canManage}
          canPay={canPay}
          onClose={() => setOpen(null)}
          onDone={(message) => {
            setOpen(null);
            onDone(message);
          }}
          onInvited={(answer) => {
            setOpen(null);
            onInvited(answer);
          }}
        />
      )}
    </div>
  );
}

function AgentDialog({ agent, canManage, canPay, onClose, onDone, onInvited }: { agent: Agent; canManage: boolean; canPay: boolean; onClose: () => void; onDone: (message: string) => void; onInvited: (answer: AgentInvited) => void }) {
  const t = useT();
  const [doing, setDoing] = useState<'block' | 'unblock' | 'move' | 'contract' | 'month' | null>(null);
  const again = useInviteAgain();
  const block = useBlockAgent();
  const unblock = useUnblockAgent();

  const { in_progress: inProgress, open } = agent.places;
  if (doing === 'contract') return <ContractDialog agent={agent} canManage={canManage} onClose={() => setDoing(null)} onDone={onDone} />;
  if (doing === 'month') return <MonthDialog agent={agent} canPay={canPay} onClose={() => setDoing(null)} onDone={onDone} />;
  if (doing === 'move') return <MovePlacesDialog agent={agent} count={inProgress + open} open={open} onClose={() => setDoing(null)} onDone={onDone} />;
  if (doing) {
    const change = doing === 'block' ? block : unblock;
    return (
      <ReasonDialog
        title={`${t(`agents_${doing}`)}: ${agent.name}`}
        text={t(`agents_${doing}Text`)}
        submitLabel={t(`agents_${doing}`)}
        tone={doing === 'block' ? 'danger' : 'primary'}
        busy={change.isPending}
        error={change.error && !fieldError(change.error, 'reason') ? errorText(change.error, t) : null}
        reasonError={fieldError(change.error, 'reason')}
        onClose={() => setDoing(null)}
        onSubmit={(reason) => (doing === 'block' ? block.mutate({ id: agent.id, reason }, { onSuccess: ({ message }) => onDone(message) }) : unblock.mutate({ id: agent.id, reason }, { onSuccess: ({ data }) => onInvited(data) }))}
      />
    );
  }

  const dates = [
    ['agents_inviteUntil', agent.invite_expires_at],
    ['agents_joined', agent.joined_at],
    ['agents_lastSeen', agent.last_seen_at],
    ['agents_blockedAt', agent.blocked_at],
  ] as const;
  return (
    <Dialog open title={agent.name} busy={again.isPending} closeLabel={t('close')} onClose={onClose}>
      <div className="flex flex-col gap-4">
        <div className="flex flex-wrap items-center gap-x-4 gap-y-2 text-body">
          <Pill tone={AGENT_TONE[agent.state]}>{agent.state_label}</Pill>
          <Phone phone={agent.phone} />
          {agent.telegram_username && (
            <a href={`https://t.me/${agent.telegram_username}`} target="_blank" rel="noopener noreferrer" className="inline-flex min-h-11 items-center font-bold text-brand hover:underline">
              @{agent.telegram_username}
            </a>
          )}
        </div>
        <dl className="divide-y divide-line">
          <Row label={t('agents_colArea')} value={agent.area} />
          {dates.map(([label, at]) => at && <Row key={label} label={t(label)} value={when(at)} />)}
          {agent.block_reason && <Row label={t('agents_blockReason')} value={agent.block_reason} />}
          {NUMBERS.map(([key, label]) => (
            <Row key={key} label={t(label)} value={agent.places[key]} strong />
          ))}
        </dl>
        <FormError message={again.error ? errorText(again.error, t) : null} />
        <div className="flex gap-2 [&>*]:flex-1">
          <Button variant="secondary" disabled={again.isPending} onClick={() => setDoing('month')}>
            {t('agents_pay')}
          </Button>
          <Button variant="secondary" disabled={again.isPending} onClick={() => setDoing('contract')}>
            {t('agents_contract')}
          </Button>
        </div>
        {canManage && (
          <div className="flex flex-wrap gap-2 [&>*]:flex-1">
            {agent.state === 'invited' && (
              <Button loading={again.isPending} onClick={() => again.mutate({ id: agent.id }, { onSuccess: ({ data }) => onInvited(data) })}>
                {t('agents_inviteAgain')}
              </Button>
            )}
            {inProgress + open > 0 && (
              <Button variant={agent.state === 'blocked' ? 'primary' : 'secondary'} disabled={again.isPending} onClick={() => setDoing('move')}>
                {t('agents_move')}
              </Button>
            )}
            {agent.state === 'blocked' ? (
              <Button variant="secondary" onClick={() => setDoing('unblock')}>
                {t('agents_unblock')}
              </Button>
            ) : (
              <Button variant="danger" disabled={again.isPending} onClick={() => setDoing('block')}>
                {t('agents_block')}
              </Button>
            )}
          </div>
        )}
      </div>
    </Dialog>
  );
}
