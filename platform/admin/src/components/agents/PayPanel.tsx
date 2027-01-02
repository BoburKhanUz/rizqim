'use client';

import Link from 'next/link';
import { useSearchParams } from 'next/navigation';
import { useState, type ComponentProps, type ReactNode } from 'react';
import { ChevronRight, ListPlus } from 'lucide-react';
import { Button, Card, FormError, Pill, Section } from '@rizqim/ui';
import { keyAfter, useAgentPay, useMakePayList, type AgentPayPage, type Payout } from '@/lib/api/agents';
import { ApiError } from '@/lib/api/client';
import { idempotencyKey } from '@/lib/api/orders';
import { errorText } from '@/lib/errors';
import { dayMonth, daySpan } from '@/lib/format';
import { useCan } from '../AuthProvider';
import { LoadState } from '../delivery/LoadState';
import { uzs } from '../finance/financeModel';
import { useT } from '../I18nProvider';
import { LIST_TONE } from './agentsModel';
import { ContractDialog } from './ContractDialog';
import { CorrectionDialog } from './CorrectionDialog';
import { PayList } from './PayList';
import { PayTable, PayTiles, TypedLate } from './PayParts';

// To'lov: what the agents have earned in the period that is next, and the lists of those before it. A list by its link:
// ?tab=pay&list=<id>, as "Bugun" gives it. `children`: what stands under it all
export function PayPanel({ canPay, canManage, onDone, children }: { canPay: boolean; canManage: boolean; onDone: (message: string | null) => void; children: ReactNode }) {
  const list = Number(useSearchParams().get('list')) || null;
  const go = (id: number | null) => {
    window.history[id ? 'pushState' : 'replaceState'](null, '', `/agents?tab=pay${id ? `&list=${id}` : ''}`);
    window.scrollTo(0, 0);
  };
  const open = (id: number) => {
    onDone(null);
    go(id);
  };
  if (list) {
    return (
      <PayList
        key={list}
        id={list}
        canPay={canPay}
        onDone={onDone}
        onBack={() => {
          onDone(null);
          go(null);
        }}
      />
    );
  }
  return (
    <>
      <Overview canPay={canPay} canManage={canManage} onOpen={open} onDone={onDone} />
      {children}
    </>
  );
}

function Overview({ canPay, canManage, onOpen, onDone }: { canPay: boolean; canManage: boolean; onOpen: (id: number) => void; onDone: (message: string) => void }) {
  const t = useT();
  const pay = useAgentPay();
  const make = useMakePayList();
  const [key, setKey] = useState(idempotencyKey);
  const [correcting, setCorrecting] = useState<Payout['agent'] | null>(null);
  const page = pay.data?.pages[0];
  if (!page) return <LoadState query={pay} />;
  const { next, why_not: whyNot } = page;
  const rows = pay.data!.pages.flatMap((one) => one.lists);
  // Somebody was first: their list
  const there = make.error instanceof ApiError && make.error.code === 'list_exists' ? Number(make.error.data.list_id) || null : null;
  // What is not set stands among the warnings already
  const words = whyNot ? (whyNot.reason === 'payday_unset' || whyNot.reason === 'tax_unset' ? null : whyNot.text) : t(canPay ? 'agents_listMakeText' : 'agents_listMakeWait');

  return (
    <div className="flex flex-col gap-4">
      <Warnings page={page} canPay={canPay} canManage={canManage} onDone={onDone} />
      {next && (
        <>
          <div>
            <h2 className="text-headline font-bold text-fg">{t('agents_payPeriod', { period: daySpan(next.period_from, next.period_to) })}</h2>
            <p className="text-footnote text-fg-muted">{t('agents_payOn', { day: dayMonth(next.pays_on) })}</p>
          </div>
          {next.payouts.length > 0 && (
            <>
              <PayTiles totals={next.totals} payouts={next.payouts} paysOn={next.pays_on} />
              <PayTable
                payouts={next.payouts}
                totals={next.totals}
                detail={
                  canPay
                    ? (row) => (
                        <div className="flex flex-col items-start gap-3">
                          <TypedLate contract={row.contract} />
                          <Button variant="secondary" aria-label={t('agents_correctOf', { name: row.agent.name })} onClick={() => setCorrecting(row.agent)}>
                            {t('agents_correct')}
                          </Button>
                        </div>
                      )
                    : undefined
                }
              />
            </>
          )}
          {words && (
            <Card className="flex flex-wrap items-center gap-3">
              <div className="flex min-w-60 flex-1 flex-col gap-2">
                <p className="text-body font-bold text-fg">{words}</p>
                <FormError message={make.error ? errorText(make.error, t) : null} />
              </div>
              {there !== null ? (
                <Button className="max-sm:w-full" onClick={() => onOpen(there)}>
                  {t('agents_listOpen')}
                </Button>
              ) : (
                canPay &&
                !whyNot && (
                  <Button
                    icon={ListPlus}
                    className="max-sm:w-full"
                    loading={make.isPending}
                    onClick={() =>
                      make.mutate(
                        { key },
                        {
                          onSuccess: ({ data, message }) => {
                            onOpen(data.id);
                            onDone(message);
                          },
                          onError: (error) => setKey(keyAfter(key, error)),
                        },
                      )
                    }
                  >
                    {t('agents_listMake')}
                  </Button>
                )
              )}
            </Card>
          )}
        </>
      )}
      {correcting && (
        <CorrectionDialog
          agent={correcting}
          onClose={() => setCorrecting(null)}
          onDone={(message) => {
            setCorrecting(null);
            onDone(message);
          }}
        />
      )}
      {rows.length > 0 && (
        <Section title={t('agents_lists')}>
          <Card padded={false} className="overflow-hidden">
            <ul aria-label={t('agents_lists')} className="divide-y divide-line">
              {rows.map((row) => (
                <li key={row.id}>
                  <button type="button" onClick={() => onOpen(row.id)} className="flex min-h-14 w-full items-center gap-3 px-4 py-3 text-left hover:bg-surface-2 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-brand">
                    <span className="flex min-w-0 flex-1 flex-col items-start gap-1">
                      <span className="flex flex-wrap items-center gap-2">
                        <span className="text-body font-bold text-fg">{daySpan(row.period_from, row.period_to)}</span>
                        <Pill tone={LIST_TONE[row.state]}>{row.state_label}</Pill>
                      </span>
                      {row.state === 'approved' && <span className="text-footnote text-fg-muted">{t('agents_listPaid', { paid: row.paid.payouts, all: row.paid.of })}</span>}
                    </span>
                    <span className="text-right text-body font-bold text-fg">{uzs(row.totals.net)}</span>
                    <ChevronRight aria-hidden="true" className="size-5 shrink-0 text-fg-muted" />
                  </button>
                </li>
              ))}
            </ul>
          </Card>
        </Section>
      )}
      {pay.hasNextPage && (
        <Button variant="secondary" loading={pay.isFetchingNextPage} onClick={() => void pay.fetchNextPage()}>
          {t('agents_listMore')}
        </Button>
      )}
    </div>
  );
}

type Correcting = Pick<ComponentProps<typeof CorrectionDialog>, 'agent' | 'minus' | 'place'>;

// What keeps somebody from being paid: settings not typed, agents whom no contract covers or soon will not, or who owe; and what was
// paid for orders given back since. A press leads to what settles it, for who may
function Warnings({ page, canPay, canManage, onDone }: { page: AgentPayPage; canPay: boolean; canManage: boolean; onDone: (message: string) => void }) {
  const t = useT();
  const { can } = useCan();
  const [agent, setAgent] = useState<{ id: number; name: string } | null>(null);
  const [correcting, setCorrecting] = useState<Correcting | null>(null);
  // A list can be made without the taxes when nobody in it has any withheld: "no list" is said only when the server says it
  const unset = ([['payday_unset', page.unset.payday, t('agents_unsetPayday')], ['tax_unset', page.unset.tax, t('agents_unsetTax')]] as const)
    .filter(([, missing]) => missing)
    .map(([reason, , text]) => (page.why_not?.reason === reason ? t('agents_unsetNoList', { text }) : text));
  const typeContract = (id: number, name: string) => (canManage ? () => setAgent({ id, name }) : undefined);
  const correct = (what: Correcting) => (canPay ? () => setCorrecting({ ...what, minus: true }) : undefined);
  const owing = (old: boolean) =>
    page.debts.filter((debt) => debt.old === old).map(({ agent: { id, name }, contract, sum }) => ({ key: contract.id, text: t('agents_debtRow', { name, sum: uzs(sum) }), press: old ? correct({ agent: { id, name } }) : undefined }));
  const named = [
    {
      title: t('agents_noContract'),
      rows: page.no_contract.map(({ id, name, ended_on, starts_on }) => ({
        key: id,
        text: starts_on ? t('agents_startsOn', { name, day: dayMonth(starts_on) }) : ended_on ? t('agents_endedOn', { name, day: dayMonth(ended_on) }) : name,
        press: typeContract(id, name),
      })),
    },
    { title: t('agents_endingSoon'), rows: page.ending_soon.map(({ id, name, ends_on }) => ({ key: id, text: t('agents_endsOn', { name, day: dayMonth(ends_on) }), press: typeContract(id, name) })) },
    { title: t('agents_debtsOld'), note: t('agents_debtsOldText'), rows: owing(true) },
    { title: t('agents_debts'), note: t('agents_debtsText'), rows: owing(false) },
    {
      title: t('agents_givenBack'),
      note: t('agents_givenBackText'),
      rows: page.openings_given_back.map(({ agent: { id, name }, place, counted, counted_now: now }) => ({ key: place.uuid, text: t('agents_givenBackRow', { name, place: place.name, counted, now }), press: correct({ agent: { id, name }, place }) })),
    },
  ];
  const box = 'flex flex-col gap-1 rounded-card bg-warning-soft px-4 py-3 text-warning-soft-fg';
  return (
    <>
      {unset.length > 0 && (
        <div className={box}>
          {unset.map((text) => (
            <p key={text} className="text-body font-bold">
              {text}
            </p>
          ))}
          {can('system.manage') && (
            <Link href="/system?tab=settings" className="inline-flex min-h-11 items-center self-start text-body font-bold underline">
              {t('agents_toSettings')}
            </Link>
          )}
        </div>
      )}
      {named.map(
        ({ title, note, rows }) =>
          rows.length > 0 && (
            <div key={title} className={box}>
              <h2 className="text-body font-bold">{title}</h2>
              {note && <p className="text-footnote">{note}</p>}
              <ul className="flex flex-wrap gap-x-6">
                {rows.map(({ key, text, press }) => (
                  <li key={key}>
                    {press ? (
                      <button type="button" className="min-h-11 text-left text-body underline" onClick={press}>
                        {text}
                      </button>
                    ) : (
                      <span className="text-body">{text}</span>
                    )}
                  </li>
                ))}
              </ul>
            </div>
          ),
      )}
      {correcting && (
        <CorrectionDialog
          {...correcting}
          onClose={() => setCorrecting(null)}
          onDone={(message) => {
            setCorrecting(null);
            onDone(message);
          }}
        />
      )}
      {agent && (
        <ContractDialog
          agent={agent}
          canManage={canManage}
          onClose={() => setAgent(null)}
          onDone={(message) => {
            setAgent(null);
            onDone(message);
          }}
        />
      )}
    </>
  );
}
