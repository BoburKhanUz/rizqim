'use client';

import { useState } from 'react';
import { Button, Dialog, Field, fieldClass } from '@rizqim/ui';
import { useAgentMonth, type AgentMonth } from '@/lib/api/agents';
import { dayMonth, daySpan, monthName } from '@/lib/format';
import { LoadState } from '../delivery/LoadState';
import { uzs } from '../finance/financeModel';
import { Row } from '../finance/ReasonDialog';
import { useT } from '../I18nProvider';
import { signed } from './agentsModel';
import { CorrectionDialog } from './CorrectionDialog';

// "Haqi": a month of an agent's pay, as the agent sees it in the app
export function MonthDialog({ agent, canPay, onClose, onDone }: { agent: { id: number; name: string }; canPay: boolean; onClose: () => void; onDone: (message: string) => void }) {
  const t = useT();
  const [month, setMonth] = useState('');
  const query = useAgentMonth(agent.id, month);
  // The months to choose from stay while another one loads, or fails to
  const [months, setMonths] = useState<string[]>([]);
  const data = query.data;
  if (data && months.length === 0) setMonths(data.pay.months);
  const [correcting, setCorrecting] = useState(false);
  if (correcting) return <CorrectionDialog agent={agent} onClose={() => setCorrecting(false)} onDone={onDone} />;
  return (
    <Dialog open title={t('agents_payOf', { name: agent.name })} closeLabel={t('close')} onClose={onClose}>
      <div className="flex flex-col gap-4">
        {months.length > 1 && (
          <Field label={t('agents_month')}>
            {(control) => (
              <select {...control} className={fieldClass} value={month || months[0]} onChange={(event) => setMonth(event.target.value)}>
                {months.map((one) => (
                  <option key={one} value={one}>
                    {`${monthName(one)} ${one.slice(0, 4)}`}
                  </option>
                ))}
              </select>
            )}
          </Field>
        )}
        {data ? <Month data={data} /> : <LoadState query={query} />}
        {canPay && data && data.contracts.length > 0 && (
          <Button variant="secondary" onClick={() => setCorrecting(true)}>
            {t('agents_correct')}
          </Button>
        )}
      </div>
    </Dialog>
  );
}

function Month({ data: { pay, contracts } }: { data: AgentMonth }) {
  const t = useT();
  const { opening, share, floor, next } = pay;
  const earned = Number(pay.total) !== 0 || next !== null || pay.debt !== null;
  const last = new Date(Date.UTC(Number(pay.month.slice(0, 4)), Number(pay.month.slice(5, 7)), 0)).toISOString().slice(0, 10);
  const openingNote = ({ state, counted, need, left_days }: AgentMonth['pay']['places'][number]['opening']) => t(`agents_opening_${state}`, { have: counted ?? 0, need: need ?? 0, days: left_days ?? 0 });
  // Nothing set is said in words, not as a nought
  const sums = [
    (share.set || Number(share.sum) !== 0) && ([t('agents_monthShare', { count: share.places }), uzs(share.sum)] as const),
    (opening.set || Number(opening.sum) !== 0) && ([t('agents_monthOpenings', { count: opening.count }), uzs(opening.sum)] as const),
    floor && ([t('agents_monthFloor', { sum: uzs(floor.sum) }), floor.filled ? t('agents_monthFilled', { sum: uzs(floor.filled) }) : floor.needs.map(({ label, have, need }) => `${label}: ${have} / ${need}`).join(', ')] as const),
  ].filter((row) => !!row);

  return (
    <div className="flex flex-col gap-4">
      {contracts.length === 0 && <p className="text-body text-fg">{t('agents_contractsNone')}</p>}
      {sums.length === 0 && !earned ? (
        contracts.length > 0 && <p className="text-body text-fg">{t('agents_monthUnset')}</p>
      ) : (
        <dl className="divide-y divide-line">
          <Row label={t('agents_monthTotal', { days: daySpan(`${pay.month}-01`, pay.today.startsWith(pay.month) ? pay.today : last) })} value={uzs(pay.total)} strong />
          {sums.map(([label, value]) => (
            <Row key={label} label={label} value={value} />
          ))}
          {pay.corrections.map(({ on, amount, reason, place }) => (
            <Row key={`${on}${amount}${reason}`} label={`${t('agents_correct')}, ${[dayMonth(on), place?.name].filter(Boolean).join(', ')}. ${reason}`} value={signed(amount)} />
          ))}
          {pay.debt !== null && pay.today.startsWith(pay.month) && <Row label={t('agents_monthDebt')} value={uzs(pay.debt)} />}
          {next && <Row label={t(next.late ? 'agents_monthLate' : 'agents_monthNext', { day: dayMonth(next.pays_on) })} value={uzs(next.net ?? next.gross)} strong />}
        </dl>
      )}
      {pay.paid.length > 0 && (
        <section>
          <h3 className="text-footnote font-bold text-fg-muted">{t('agents_monthPaid')}</h3>
          <dl className="divide-y divide-line">
            {pay.paid.map(({ from, to, net, tax, paid_on }) => (
              <Row key={`${from}${paid_on}${net}`} label={[t('agents_monthPaidRow', { day: dayMonth(paid_on), last: dayMonth(to) }), Number(tax) > 0 && t('agents_monthTax', { sum: uzs(tax) })].filter(Boolean).join(', ')} value={uzs(net)} />
            ))}
          </dl>
        </section>
      )}
      {pay.places.length > 0 && (
        <section>
          <h3 className="text-footnote font-bold text-fg-muted">{t('agents_monthPlaces')}</h3>
          <dl className="divide-y divide-line">
            {pay.places.map((place) => (
              <Row
                key={place.uuid}
                label={
                  <>
                    <span className="block text-body text-fg [overflow-wrap:anywhere]">{place.name}</span>
                    {[t('agents_orders', { count: place.orders }), openingNote(place.opening)].join(', ')}
                  </>
                }
                value={uzs(place.sum)}
              />
            ))}
          </dl>
        </section>
      )}
    </div>
  );
}
