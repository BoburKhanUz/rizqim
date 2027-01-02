import type { ReactNode } from 'react';
import { Link, useSearchParams } from 'react-router-dom';
import { cx, Skeleton } from '@rizqim/ui';
import { sayRefusal, type Dispute, type Pay as Month } from '../api';
import { payMonths, usePay } from '../data';
import { Icon } from '../icons';
import { Bar, Failed, ListRow, NIGHT, Part, Screen, Sun, Tag } from '../ui';
import { useMonth, withMonth } from '../ways';
import { asOf, dayText, monthDays, monthText, number, payIsSet, percent, signedSum, sum, untilText } from '../words';

function MonthChooser({ month }: { month: string | null }) {
  const [, setParams] = useSearchParams();
  const known = payMonths();
  if (!known || known.months.length < 2) return null;
  const [current] = known.months;
  return (
    <div className="relative shrink-0 rounded-box bg-soft focus-within:outline-2 focus-within:outline-action">
      <select
        aria-label="Oy"
        value={month ?? current}
        onChange={({ target }) => setParams(target.value === current ? {} : { oy: target.value }, { replace: true })}
        className="min-h-11.5 max-w-44 appearance-none bg-transparent pr-10 pl-3.5 text-lead font-bold text-fg outline-none"
      >
        {known.months.map((one) => <option key={one} value={one}>{monthText(one, known.today)}</option>)}
      </select>
      <Icon name="right" size={18} className="pointer-events-none absolute top-1/2 right-3.5 -translate-y-1/2 rotate-90" />
    </div>
  );
}

function Contract({ contract }: Pick<Month, 'contract'>) {
  if (!contract || contract.state === 'cancelled') return <Sun title="Shartnoma kiritilmagan">Haq yozilishi uchun ofisga yozing.</Sun>;
  if (contract.state === 'ahead') return <Sun title={`Shartnoma ${dayText(contract.starts_on)}dan boshlanadi`}>Haq shu kundan yoziladi.</Sun>;
  if (contract.state === 'ended') return <Sun title={`Shartnoma ${dayText(contract.ends_on!)}da tugagan`}>Yangi haq yozilmaydi. Davom etish uchun ofisga yozing.</Sun>;
  return null;
}

/** A payment takes everything earned up to its last day and not paid yet, of the months before too. */
const upTo = (last: string): string => `${untilText(last)} yozilgan haq uchun`;

const withheld = (tax: string | null): string => (Number(tax) > 0 ? `, ${sum(tax)} soliq ushlangan` : '');

function Next({ next }: { next: NonNullable<Month['next']> }) {
  const known = next.net !== null;
  const period = upTo(next.to);
  return (
    <div className="mt-3 flex flex-wrap items-center gap-x-2.5 gap-y-1 rounded-box bg-on-night/10 px-3.25 py-2.75 text-lead">
      <span className="min-w-[min-content] flex-1 basis-36">
        {dayText(next.pays_on)}da {next.late ? "to'lanishi kerak edi, hali to'lanmagan" : "to'lanadi"}
        <span className="block text-footnote text-night-muted">
          {!known ? `${period}, soliq hali ayirilmagan` : period + withheld(next.tax)}
        </span>
      </span>
      <b className="font-extrabold">{sum(next.net ?? next.gross)}</b>
    </div>
  );
}

function Total({ pay, now }: { pay: Month; now: boolean }) {
  const { next, debt } = pay;
  return (
    <section className={cx(NIGHT, 'p-4.5')}>
      <p className="text-note text-night-muted">{monthDays(pay.month, pay.today)}</p>
      <p className="mt-0.5 text-[clamp(26px,8.7vw,34px)] leading-10 font-extrabold tracking-[-0.8px]">{sum(pay.total)}</p>
      {now && debt === null && pay.places.length === 0 && Number(pay.total) === 0 && <p className="mt-2 text-lead text-night-muted">Birinchi joyingiz ochilganda haq shu yerda ko'rinadi.</p>}
      {Number(pay.total) < 0 && <p className="mt-2 text-lead text-night-muted">Qaytarilgan haq yozilganidan ko'p. Farqi keyingi haqingizdan olinadi.</p>}
      {now && debt !== null && <p className="mt-2 text-lead text-night-muted">Oldingi oylardan {sum(debt)} qarzingiz qolgan. U {next ? "shu to'lovdan ayirilgan" : "keyingi to'lovdan ayiriladi"}.</p>}
      {next && (now || next.from.startsWith(pay.month)) && <Next next={next} />}
    </section>
  );
}

const Line = ({ title, note, side, to }: { title: string; note: string; side: string | null; to?: string }) => {
  const inside = (
    <>
      <span className="min-w-0 flex-1">
        {title}
        <span className="block text-note leading-[1.29] text-fg-muted">{note}</span>
      </span>
      {side !== null && <b className={cx('font-extrabold whitespace-nowrap', !to && 'pr-7')}>{side}</b>}
      {to && <Icon name="right" size={18} className="text-fg-muted" />}
    </>
  );
  const look = 'flex min-h-11 items-center gap-2.5 text-item';
  return to ? <Link to={to} className={look}>{inside}</Link> : <div className={look}>{inside}</div>;
};

function Kinds({ pay, month }: { pay: Month; month: string | null }) {
  const { share, opening } = pay;
  const [shares, openings] = [Number(share.sum), Number(opening.sum)];
  const unset = 'Hali belgilanmagan';
  const one = share.set && share.percent === share.later_percent;
  const fromOpenings = (): string => {
    if (openings < 0) return 'Bekor qilingan haq ayirildi';
    if (opening.count === 0) return opening.set ? `Har bir joy uchun ${number(opening.sum_each)}` : unset;
    return opening.set && opening.count * Number(opening.sum_each) === openings ? `${opening.count} ta × ${number(opening.sum_each)}` : `${opening.count} ta joy`;
  };
  return (
    <section className="rounded-button bg-soft p-3.5">
      <Line
        to={withMonth('/haqim/joylar', month)}
        title={one ? `Buyurtmalardan ${percent(share.percent!)}` : 'Buyurtmalardan'}
        note={share.set || shares !== 0 ? `RIZQIM komissiyasidan${share.places > 0 ? `, ${share.places} joy` : ''}` : unset}
        side={share.set || shares !== 0 ? number(share.sum) : null}
      />
      <div className="my-2.25 h-px bg-line" />
      <Line title="Ochilgan joylar" note={fromOpenings()} side={opening.set || openings !== 0 ? number(opening.sum) : null} />
    </section>
  );
}

function Floor({ pay, now }: { pay: Month; now: boolean }) {
  const floor = pay.floor!;
  const met = floor.needs.every(({ have, need }) => have >= need);
  const words = (): string => {
    if (now) return `${floor.needs.length > 1 ? 'Shartlar' : 'Shart'} bajarilsa, farqini RIZQIM qo'shadi.`;
    if (floor.filled !== null) return `RIZQIM ${sum(floor.filled)} farqini qo'shdi.`;
    return met ? "Farq qo'shilmagan." : "Shart bajarilmagan, farq qo'shilmaydi.";
  };
  return (
    <section className="rounded-[20px] bg-sun px-4 py-3.75 text-on-sun">
      <h2 className="text-press leading-[1.35] font-extrabold">{now ? 'Shu oy' : monthText(pay.month, pay.today)} kamida {sum(floor.sum)}</h2>
      <p className="text-note">{words()}</p>
      {floor.needs.map(({ key, label, have, need }) => (
        <div key={key} className="mt-3">
          <div className="mb-1.25 flex gap-3 text-lead">
            <span className="flex-1">{label}</span>
            <b className="font-extrabold">{have} / {need}</b>
          </div>
          <Bar label={label} have={have} need={need} look="bg-ink" track="bg-on-sun/15" />
        </div>
      ))}
    </section>
  );
}

const answerOf = ({ state, answer, due_on }: Dispute, today: string): string =>
  state === 'answered' ? (answer ?? '') : due_on && due_on >= today ? `Javob ${untilText(due_on)} keladi` : 'Ofis javobini kuting';

/** A title with lines under it. */
function List<Item>({ title, items, children }: { title: string; items: Item[]; children: (item: Item, last: boolean) => ReactNode }) {
  if (items.length === 0) return null;
  return (
    <>
      <Part title={title} />
      <div className="-mt-1.5">{items.map((item, index) => children(item, index === items.length - 1))}</div>
    </>
  );
}

function Whole({ pay, month }: { pay: Month; month: string | null }) {
  const now = pay.month === pay.today.slice(0, 7);
  // What was asked is told of every month: under a past one only what is of it
  const asked = pay.disputes.filter((one) => one.month === pay.month || (now && (one.state === 'open' || one.answered_at!.slice(0, 7) === pay.month)));
  const signed = pay.contract !== null && pay.contract.state !== 'cancelled';
  const earned = Number(pay.total) !== 0 || pay.next !== null || pay.debt !== null;
  return (
    <>
      <Contract contract={pay.contract} />
      {signed && !payIsSet(pay) && !earned && <p className="rounded-button bg-soft p-3.5 text-lead">Haqingiz qancha bo'lishi hali belgilanmagan. Ofis belgilagach, shu yerda ko'rinadi.</p>}
      {(earned || (signed && payIsSet(pay))) && (
        <>
          <Total pay={pay} now={now} />
          <Kinds pay={pay} month={month} />
        </>
      )}
      {pay.floor && <Floor pay={pay} now={now} />}
      <List title="Tuzatish" items={pay.corrections}>
        {({ on, amount, reason, place }, last) => <ListRow key={`${on}${amount}${reason}`} title={signedSum(amount)} note={<>{dayText(on)}{place && `, ${place.name}`}. {reason}</>} last={last} />}
      </List>
      <List title="Xabarlaringiz" items={asked}>
        {(one, last) => (
          <ListRow
            key={one.uuid}
            title={one.kind_label}
            note={<>{one.place && <span className="block">{one.place.name}</span>}<span className={cx('block', one.state === 'answered' && 'text-fg')}>{answerOf(one, pay.today)}</span></>}
            side={<Tag tone={one.state === 'answered' ? 'good' : 'sun'}>{one.state === 'answered' ? 'Javob keldi' : 'Kutilmoqda'}</Tag>}
            last={last}
          />
        )}
      </List>
      <List title="To'langan" items={pay.paid}>
        {({ from, to, net, tax, paid_on }, last) => <ListRow key={`${from}${paid_on}${net}`} title={sum(net)} note={`${dayText(paid_on)}, ${upTo(to)}${withheld(tax)}`} side={<Tag tone="good">To'landi</Tag>} last={last} />}
      </List>
    </>
  );
}

export function Pay() {
  const month = useMonth();
  const { data, error, refetch, dataUpdatedAt } = usePay(month);
  return (
    <Screen title="Haqim" side={<MonthChooser month={month} />} offline={asOf(dataUpdatedAt)}>
      {data ? (
        <Whole pay={data} month={month} />
      ) : error ? (
        <Failed words={sayRefusal(error)} onRetry={() => void refetch()} />
      ) : (
        <div role="status" aria-busy="true" aria-label="Yuklanmoqda" className="flex flex-col gap-3">
          <Skeleton className="h-47 w-full rounded-photo" />
          <Skeleton className="h-33 w-full rounded-button" />
        </div>
      )}
    </Screen>
  );
}
