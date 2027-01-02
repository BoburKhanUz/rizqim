import { useState } from 'react';
import { newIdempotencyKey } from '../../lib/idempotency';
import { platform } from '../../platform';
import { call, isReason, NoAnswer, sayRefusal, type Dispute, type DisputeKind, type Pay } from '../api';
import { askPay, usePay } from '../data';
import { notes } from '../drafts/store';
import { Icon } from '../icons';
import { useNet } from '../net';
import { Chip, Failed, Label, MainButton, Rows, Screen, SelectField, Sun, TextArea, Wrong } from '../ui';
import { useMonth, withMonth } from '../ways';
import { dayText, monthText, pictureOf, untilText } from '../words';

const KINDS: readonly (readonly [DisputeKind, string])[] = [
  ['orders', 'Buyurtma kam yozilgan'],
  ['opening', 'Ochilgan joy haqi yozilmagan'],
  ['other', 'Boshqa'],
];
const LEAST = 3;
const MOST = 500;

interface Typed {
  /** Of these very words: sent again it is the same message, changed it is another one. */
  uuid: string;
  month: string;
  place: string | null;
  kind: DisputeKind | null;
  text: string;
}

const until = (due: string | null, today: string): string => (due && due >= today ? `Javob ${untilText(due)} keladi.` : 'Ofis javobini kuting.');

function Form({ pay, onSent }: { pay: Pay; onSent: (sent: Dispute) => void }) {
  const blank: Typed = { uuid: newIdempotencyKey(), month: pay.month, place: pay.places.length === 1 ? pay.places[0].uuid : null, kind: null, text: '' };
  const [typed, setTyped] = useState<Typed>(() => {
    const kept = notes.read<Typed | null>('xato', null);
    return kept?.month === pay.month ? kept : blank;
  });
  const [tried, setTried] = useState(false);
  const [busy, setBusy] = useState(false);
  const [problem, setProblem] = useState<unknown>(null);
  const { online } = useNet();
  // "No internet" is over once it is back: what was typed waits for another press
  const refused = problem === null || (problem instanceof NoAnswer && online) ? null : sayRefusal(problem);
  const change = (part: Partial<Typed>) => {
    const next = { ...typed, ...part, uuid: newIdempotencyKey() };
    setTyped(next);
    setProblem(null);
    notes.write('xato', next);
  };

  const place = pay.places.find(({ uuid }) => uuid === typed.place) ?? null;
  const text = typed.text.trim();
  const other = typed.kind === 'other';
  const wrong = {
    place: !place && !other ? 'Joyni tanlang.' : null,
    kind: typed.kind ? null : "Nima noto'g'riligini tanlang.",
    text: other && text === '' ? "Nima noto'g'riligini yozing." : text !== '' && text.length < LEAST ? "Bir-ikki so'z bilan yozing." : null,
  };
  const waiting = pay.disputes.find((one) => one.state === 'open' && one.month === pay.month && one.kind === typed.kind && (one.place?.uuid ?? null) === (place?.uuid ?? null));

  const send = async () => {
    setTried(true);
    if (wrong.place || wrong.kind || wrong.text) return;
    setBusy(true);
    setProblem(null);
    try {
      const sent = await call<Dispute>('POST', '/pay/disputes', { body: { uuid: typed.uuid, month: pay.month, place_uuid: place?.uuid ?? null, kind: typed.kind, text: text || null } });
      notes.write('xato', null);
      platform.haptic('success');
      onSent(sent);
      void askPay();
    } catch (error) {
      platform.haptic('error');
      setProblem(error);
      if (isReason(error, 'dispute_open')) void askPay();
    } finally {
      setBusy(false);
    }
  };

  const promise = [
    pay.dispute_days && `Javob ${pay.dispute_days} kun ichida keladi.`,
    `Qolgan haqingiz kutib turmaydi${pay.next && !pay.next.late ? `, ${dayText(pay.next.pays_on)}da to'lanadi` : ''}.`,
  ].filter(Boolean).join(' ');

  return (
    <Screen title="Xato haqida yozish" back={withMonth('/haqim/joylar', useMonth())} gap="gap-5" foot={<MainButton busy={busy} disabled={waiting !== undefined} onClick={() => void send()}>Yuborish</MainButton>}>
      <SelectField label={`Qaysi joy? ${monthText(pay.month, pay.today)} oyi`} picture={pictureOf(place?.kind)} value={place?.uuid ?? ''} wrong={tried ? wrong.place : null} onChange={({ target }) => change({ place: target.value || null })}>
        <option value="">{other ? "Joyga bog'liq emas" : 'Joyni tanlang'}</option>
        {pay.places.map(({ uuid, name }) => <option key={uuid} value={uuid}>{name}</option>)}
      </SelectField>
      <div role="group" aria-label="Nima noto'g'ri?">
        <Label>Nima noto'g'ri?</Label>
        <div className="flex flex-wrap gap-2 [&>button]:shrink [&>button]:text-left">
          {KINDS.map(([kind, label]) => <Chip key={kind} on={typed.kind === kind} onClick={() => change({ kind })}>{label}</Chip>)}
        </div>
        {tried && wrong.kind && <p role="alert" className="mt-1.5 text-note font-semibold text-danger">{wrong.kind}</p>}
      </div>
      <TextArea label={other ? 'Izoh' : 'Izoh, shart emas'} value={typed.text} maxLength={MOST} wrong={tried ? wrong.text : null} onChange={({ target }) => change({ text: target.value })} />
      {waiting ? <Sun title="Bu haqda yozgansiz">{until(waiting.due_on, pay.today)}</Sun> : refused ? <Wrong>{refused}</Wrong> : <p className="text-lead text-fg-muted">{promise}</p>}
    </Screen>
  );
}

const Sent = ({ sent, today }: { sent: Dispute; today: string }) => {
  const back = withMonth('/haqim', useMonth());
  return (
    <Screen title="" back={back} foot={<MainButton ink to={back}>Haqimga qaytish</MainButton>}>
      <div className="flex flex-col items-center px-2 pt-16 text-center">
        <span className="grid size-20 place-items-center rounded-full bg-success text-on-success"><Icon name="ok" size={40} width={3} /></span>
        <h2 role="status" className="mt-6 text-step font-extrabold">Ofisga yuborildi</h2>
        <p className="mt-2 text-item text-fg-muted">{until(sent.due_on, today)} Uni shu yerda, Haqim bo'limida o'qiysiz.</p>
      </div>
    </Screen>
  );
};

/** "Xato haqida yozish": the office answers, no payment waits for it. */
export function PayWrong() {
  const month = useMonth();
  const { data, error, refetch } = usePay(month);
  const [sent, setSent] = useState<Dispute | null>(null);
  if (data && sent) return <Sent sent={sent} today={data.today} />;
  if (data) return <Form key={data.month} pay={data} onSent={setSent} />;
  return (
    <Screen title="Xato haqida yozish" back={withMonth('/haqim/joylar', month)}>
      {error ? <Failed words={sayRefusal(error)} onRetry={() => void refetch()} /> : <Rows count={3} />}
    </Screen>
  );
}
