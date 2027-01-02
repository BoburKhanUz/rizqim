'use client';

import { useState, type ReactNode } from 'react';
import { ChevronDown } from 'lucide-react';
import { Card, cx } from '@rizqim/ui';
import type { Payout, PayTotals } from '@/lib/api/agents';
import { dayMonth, when } from '@/lib/format';
import { uzs } from '../finance/financeModel';
import { useT } from '../I18nProvider';
import { bare, percent, wholeDay } from './agentsModel';

// Said only of a contract typed after its first day: days gone by are paid for
export function TypedLate({ contract }: { contract: Payout['contract'] }) {
  const t = useT();
  return contract.typed_late && <p className="text-footnote text-fg [overflow-wrap:anywhere]">{t('agents_typedLate', { day: wholeDay(contract.starts_on), time: when(contract.typed_at), name: contract.typed_by?.name ?? '—' })}</p>;
}

// What a list takes: to the cards, both taxes, all of it. While the taxes are not set only what was earned is known
export function PayTiles({ totals, payouts, paysOn }: { totals: PayTotals; payouts: readonly Payout[]; paysOn: string | null }) {
  const t = useT();
  const { net, tax, social, cost } = totals;
  // Named only when it is one for everybody
  const withPercent = (label: string, key: 'tax_percent' | 'social_percent') => {
    const all = [...new Set(payouts.map((row) => row[key]).filter((value) => value !== null))];
    return all.length === 1 ? t('agents_withPercent', { label, percent: percent(all[0]!) }) : label;
  };
  const tiles =
    net === null || tax === null || social === null || cost === null
      ? [[t('agents_grossOnly'), totals.gross, t('agents_grossOnlyNote')] as const]
      : ([
          [t('agents_toCards'), net, paysOn ? t('agents_toCardsNote', { day: dayMonth(paysOn), count: totals.agents }) : t('agents_toCardsCount', { count: totals.agents })],
          [withPercent(t('agents_tax'), 'tax_percent'), tax, t('agents_taxNote')],
          [withPercent(t('agents_social'), 'social_percent'), social, t('agents_socialNote')],
          [t('agents_cost'), cost, t('agents_costNote')],
        ] as const);
  return (
    <ul className={cx('grid gap-3', tiles.length > 1 && 'sm:grid-cols-2 xl:grid-cols-4')}>
      {tiles.map(([label, value, note]) => (
        <li key={label}>
          <Card className="flex h-full flex-col gap-1">
            <h3 className="text-footnote font-bold text-fg-muted">{label}</h3>
            <p className="text-title font-extrabold text-fg">{uzs(value)}</p>
            <p className="text-caption text-fg-muted">{note}</p>
          </Card>
        </li>
      ))}
    </ul>
  );
}

const COLUMNS = [
  ['opening_sum', 'agents_colOpenings'],
  ['share_sum', 'agents_colShare'],
  ['floor_sum', 'agents_colFloor'],
  ['correction_sum', 'agents_colCorrection'],
  ['gross', 'agents_colGross'],
  ['tax', 'agents_colTax'],
  ['net', 'agents_colNet'],
] as const;

// One grid for the head, the rows and the sum; where it has no room a row is a card, and says only what is not nought
const COLS = { plain: 'xl:grid-cols-[minmax(0,1.5fr)_repeat(7,minmax(0,1fr))]', detail: 'xl:grid-cols-[minmax(0,1.5fr)_repeat(7,minmax(0,1fr))_1.25rem]', state: 'xl:grid-cols-[minmax(0,1.5fr)_repeat(7,minmax(0,1fr))_7.5rem_1.25rem]' };

// An agent with two contracts has two rows. With `detail` a row opens what it is made of
export function PayTable<Row extends Payout>({ payouts, totals, state, detail }: { payouts: readonly Row[]; totals: PayTotals; state?: (row: Row) => ReactNode; detail?: (row: Row) => ReactNode }) {
  const t = useT();
  const [open, setOpen] = useState<number | null>(null);
  const grid = cx('xl:grid xl:items-center xl:gap-3', COLS[state ? 'state' : detail ? 'detail' : 'plain']);
  const cell = (row: Pick<Payout, 'openings' | (typeof COLUMNS)[number][0]>, key: (typeof COLUMNS)[number][0]): string => {
    const value = row[key];
    if (value === null) return '—';
    return key === 'opening_sum' && row.openings > 0 ? t('agents_openingsCell', { count: row.openings, sum: bare(value) }) : bare(value);
  };
  return (
    <Card padded={false} className="overflow-hidden">
      <div aria-hidden="true" className={cx(grid, 'hidden border-b border-line bg-surface-2 px-4 py-3 text-footnote font-bold text-fg-muted')}>
        <span>{t('agents_colName')}</span>
        {COLUMNS.map(([key, label]) => (
          <span key={key} className="text-right">
            {t('agents_inSum', { label: t(label) })}
          </span>
        ))}
        {state && <span className="pl-2">{t('agents_colState')}</span>}
      </div>
      <ul aria-label={t('agents_payTable')} className="divide-y divide-line">
        {payouts.map((row) => {
          const shown = open === row.contract.id;
          const inside = (
            <>
              <span className="flex min-w-0 flex-col">
                <span className="text-body font-bold text-fg [overflow-wrap:anywhere]">{row.agent.name}</span>
                <span className="text-caption text-fg-muted [overflow-wrap:anywhere]">{t('agents_contractNumber', { kind: t(`agents_contract_${row.contract.kind}`), number: row.contract.number })}</span>
              </span>
              <span className="grid w-full gap-x-8 gap-y-1 sm:grid-cols-2 xl:contents">
                {COLUMNS.map(([key, label]) => (
                  <span key={key} className={cx('flex items-baseline justify-between gap-2 text-footnote xl:block xl:text-right xl:text-body', Number(row[key]) === 0 && key !== 'net' && 'max-xl:hidden')}>
                    <span className="text-fg-muted xl:sr-only">{t(label)}</span>{' '}
                    <span className={cx('tabular-nums text-fg', key === 'net' ? 'font-bold' : 'max-xl:font-bold')}>{cell(row, key)}</span>
                  </span>
                ))}
              </span>
              {state && <span className="xl:pl-2">{state(row)}</span>}
              {detail && <ChevronDown aria-hidden="true" className={cx('size-5 shrink-0 text-fg-muted transition-transform max-xl:absolute max-xl:right-3 max-xl:top-3.5', shown && 'rotate-180')} />}
            </>
          );
          const look = cx(grid, 'relative flex min-h-14 w-full flex-col items-start gap-2 px-4 py-3 text-left');
          return (
            <li key={row.contract.id}>
              {detail ? (
                <button type="button" aria-expanded={shown} onClick={() => setOpen(shown ? null : row.contract.id)} className={cx(look, 'max-xl:pr-10 hover:bg-surface-2 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-brand')}>
                  {inside}
                </button>
              ) : (
                <div className={look}>{inside}</div>
              )}
              {shown && detail && <div className="border-t border-line bg-surface-2 px-4 py-4">{detail(row)}</div>}
            </li>
          );
        })}
      </ul>
      {payouts.length > 1 && (
        <div className={cx(grid, 'hidden border-t border-line bg-surface-2 px-4 py-3 text-body font-bold text-fg')}>
          <span>{t('agents_total')}</span>
          {COLUMNS.map(([key]) => (
            <span key={key} className="text-right tabular-nums">
              {cell(totals, key)}
            </span>
          ))}
        </div>
      )}
    </Card>
  );
}
