import { useState } from 'react';
import { Skeleton } from '@rizqim/ui';
import { sayRefusal, type Pay } from '../api';
import { usePay } from '../data';
import { Icon } from '../icons';
import { useMe } from '../session';
import { Failed, ListRow, MainButton, Rows, Screen, SmallButton } from '../ui';
import { useMonth, withMonth } from '../ways';
import { asOf, monthDays, number, percent, pictureOf, sum } from '../words';

/** A dish to count with, no one's in particular. */
const DISH = 75_000;
const FIRST = 5;

/** From the price of a dish to what is the agent's of it, by the server's percents. */
function How({ share }: Pick<Pay, 'share'>) {
  const { commission } = useMe();
  const kept = Math.round((DISH * Number(commission.rizqim_courier)) / 100);
  if (!share.set || kept === 0) return null;
  const steps = [
    [DISH, 'taom narxi'],
    [kept, `RIZQIM ${percent(commission.rizqim_courier)}`],
    [Math.round((kept * Number(share.percent)) / 100), `sizga ${percent(share.percent!)}`],
  ] as const;
  return (
    <section className="rounded-button bg-soft p-3.5">
      <h2 className="text-lead font-extrabold">Qanday hisoblanadi?</h2>
      <ol className="mt-2.5 flex items-center gap-1 text-center">
        {steps.map(([value, words], index) => (
          <li key={words} className="contents">
            {index > 0 && <Icon name="right" size={18} className="text-fg-muted" />}
            <span className="min-w-0 flex-1">
              <b className="block text-press leading-[1.35] font-extrabold">{number(value)}</b>
              <span className="block text-footnote leading-[1.31] break-words text-fg-muted">{words}</span>
            </span>
          </li>
        ))}
      </ol>
      {share.percent !== share.later_percent && (
        <p className="mt-2.5 text-note text-fg-muted">Joy ochilganidan keyin {share.first_months} oy {percent(share.percent!)}, undan keyin {percent(share.later_percent!)}.</p>
      )}
    </section>
  );
}

/** An order given back takes its pay away, in a month that has orders of its own too. */
const ordersOf = ({ orders, sum: brought }: Pay['places'][number]): string =>
  orders === 0 ? 'Qaytarilgan buyurtma' : `${orders} ta buyurtma${Number(brought) < 0 ? ', qaytarilgani ham bor' : ''}`;

/** "Buyurtmalardan haq": how it is counted, and how much each place brought. */
export function PayPlaces() {
  const month = useMonth();
  const { data, error, refetch, dataUpdatedAt } = usePay(month);
  const [all, setAll] = useState(false);
  const places = (data?.places ?? []).filter((place) => place.orders !== 0 || Number(place.sum) !== 0);
  const shown = all ? places : places.slice(0, FIRST);
  const known = data && (data.share.set || Number(data.share.sum) !== 0);
  return (
    <Screen
      title="Buyurtmalardan haq"
      back={withMonth('/haqim', month)}
      offline={asOf(dataUpdatedAt)}
      foot={data && data.places.length > 0 && <MainButton ink icon="message" to={withMonth('/haqim/xato', month)}>Xato bormi? Yozing</MainButton>}
    >
      {error && !data && <Failed words={sayRefusal(error)} onRetry={() => void refetch()} />}
      {!data && !error && <><Skeleton className="h-9 w-2/3" /><Rows /></>}
      {data && !known && <p className="text-item text-fg-muted">Buyurtmalardan haq hali belgilanmagan.</p>}
      {known && (
        <>
          <div>
            <p className="text-[30px] leading-9 font-extrabold tracking-[-0.5px]">{sum(data.share.sum)}</p>
            <p className="text-lead text-fg-muted">{monthDays(data.month, data.today)}{places.length > 0 ? `, ${places.length} ta joydan` : ". Hali yetkazilgan buyurtma yo'q."}</p>
          </div>
          <How share={data.share} />
          {shown.length > 0 && (
            <div>
              {shown.map((place, index) => (
                <ListRow
                  key={place.uuid}
                  picture={pictureOf(place.kind)}
                  title={place.name}
                  note={ordersOf(place)}
                  side={<b className="text-item font-extrabold whitespace-nowrap">{number(place.sum)}</b>}
                  last={index === shown.length - 1}
                />
              ))}
            </div>
          )}
          {places.length > shown.length && <SmallButton soft onClick={() => setAll(true)}>Yana {places.length - shown.length} ta joy</SmallButton>}
        </>
      )}
    </Screen>
  );
}
