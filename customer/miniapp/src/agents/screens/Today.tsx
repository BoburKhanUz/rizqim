import { useEffect } from 'react';
import { useQuery } from '@tanstack/react-query';
import { Link } from 'react-router-dom';
import { cx, Skeleton } from '@rizqim/ui';
import { mapRouteUrl } from '../../lib/openMap';
import { platform } from '../../platform';
import plate from '../../pictures/plate.webp';
import { call, sayRefusal, type Place, type Row } from '../api';
import { usePay, useToday } from '../data';
import { notes, useDrafts } from '../drafts/store';
import { Icon } from '../icons';
import { useSpot, type Spot } from '../position';
import { Bar, Failed, ListRow, MainButton, NIGHT, Part, Picture, Rows, Screen, SmallButton, Sun } from '../ui';
import { wayTo } from '../ways';
import { dayAndWeekday, GONE, monthText, noteOf, payIsSet, pictureOf, sum, today, wayText } from '../words';

interface Item {
  uuid: string;
  name: string;
  kind: string | null;
  note: string;
  bad: boolean;
  to: string;
  place: Row | null;
}

function First({ item, spot }: { item: Item; spot: Spot | null }) {
  const { place } = item;
  // The list has no phone numbers: the one of this place is asked for
  const asked = useQuery({ queryKey: ['place', item.uuid], queryFn: () => call<Place>('GET', `/places/${item.uuid}`), enabled: place !== null });
  const phone = asked.data?.call_phone;
  const note = place?.step === 'lead' && asked.data ? noteOf(asked.data) : item.note;
  const route = mapRouteUrl(place?.lat, place?.lng);
  const way = place && wayText(spot, place);
  return (
    <section className="rounded-photo border-2 border-action p-3.5">
      <Link to={item.to} className="flex items-center gap-3">
        <Picture src={pictureOf(item.kind)} size={52} />
        <span className="min-w-0 flex-1">
          <b className="block text-press leading-[1.35] font-extrabold break-words">{item.name}</b>
          <span className={`line-clamp-3 text-note leading-[1.36] ${item.bad ? 'font-bold text-danger' : 'text-fg-muted'}`}>{note}</span>
        </span>
        {way && <span className="text-note font-bold text-fg-muted">{way}</span>}
      </Link>
      <div className="mt-3 flex gap-2">
        {route ? (
          <SmallButton icon="route" grow onClick={() => platform.openExternal(route)}>Yo'lni ko'rsatish</SmallButton>
        ) : phone ? (
          <SmallButton icon="phone" grow href={`tel:${phone}`}>Qo'ng'iroq qilish</SmallButton>
        ) : (
          <SmallButton grow to={item.to}>Davom ettirish</SmallButton>
        )}
        {route && phone && (
          <a href={`tel:${phone}`} aria-label="Qo'ng'iroq qilish" className="grid min-h-11.5 w-13 place-items-center rounded-box bg-soft">
            <Icon name="phone" size={20} />
          </a>
        )}
      </div>
    </section>
  );
}

/** This month's pay in short. Not there until the office has set any of it. */
function Haq() {
  const { data, error } = usePay();
  const shown = data ? data.contract !== null && data.contract.state !== 'cancelled' && payIsSet(data) : null;
  useEffect(() => {
    if (shown !== null) notes.write('haq', shown);
  }, [shown]);
  // Its room is kept for an agent who had it the last time: the list under it does not jump
  if (!data) return !error && notes.read('haq', false) ? <Skeleton className="h-35 w-full rounded-photo" /> : null;
  if (!shown) return null;
  const places = data.floor?.needs.find(({ key }) => key === 'places');
  return (
    <Link to="/haqim" className={cx(NIGHT, 'block px-4.5 py-4')}>
      <span className="flex items-center gap-3 text-note text-night-muted">
        <span className="flex-1">{monthText(data.month, data.month)} oyidagi haqingiz</span>
        <Icon name="right" size={20} />
      </span>
      <b className="mt-0.5 block text-[clamp(24px,7.7vw,30px)] leading-9 font-extrabold tracking-[-0.5px]">{sum(data.total)}</b>
      {places && (
        <span className="mt-3.5 block">
          <Bar label="Shu oyda ochilgan joy" have={places.have} need={places.need} look="bg-action" track="bg-on-night/15" />
          <span className="mt-2 flex gap-3 text-note text-night-muted">
            <span className="flex-1">Shu oyda ochilgan joy</span>
            <b className="font-extrabold text-on-night">{places.have} / {places.need}</b>
          </span>
        </span>
      )}
    </Link>
  );
}

const Nothing = ({ visited }: { visited: number }) => (
  <div className="flex flex-col items-center px-3 pt-11.5 pb-4 text-center">
    <img src={plate} alt="" className="size-47.5 object-contain" />
    <h2 className="mt-6 text-step font-extrabold">{visited > 0 ? 'Bugungi ishlar tugadi' : "Bugun boradigan joy yo'q"}</h2>
    <p className="mt-2 text-item leading-[1.5] text-fg-muted">
      {visited > 0 ? `${visited} ta joyga bordingiz. Vaqtingiz bo'lsa, yaqin atrofdan yangi joy toping.` : "Yaqin atrofdan restoran topib, RIZQIM'ga ulang."}
    </p>
  </div>
);

export function Today() {
  const { data, error, refetch } = useToday();
  const spot = useSpot();
  const drafts = useDrafts((state) => state.drafts);
  const news = useDrafts((state) => state.news);

  const fromServer: Item[] = (data?.go ?? []).map(({ place }) => ({
    uuid: place.uuid,
    name: place.name,
    kind: place.kind,
    note: noteOf(place),
    bad: place.step === 'returned',
    to: wayTo(place.uuid, place.step),
    place,
  }));
  // Begun without internet: the server does not know of them yet
  const mine: Item[] = Object.values(drafts)
    .filter(({ uuid, version }) => version === null && !fromServer.some((item) => item.uuid === uuid))
    .sort((a, b) => b.made - a.made)
    .map(({ uuid, fields, submit }) => ({ uuid, name: fields.name, kind: fields.kind, note: submit ? 'Internet kelganda yuboriladi' : 'Boshlangan, davom ettiring', bad: false, to: wayTo(uuid, null), place: null }));
  const items = [...fromServer, ...mine];
  const visited = new Set((data?.done_today ?? []).map(({ uuid }) => uuid)).size;
  const [first, ...rest] = items;

  return (
    <Screen title="Bugun" sub={dayAndWeekday(data?.date ?? today())} foot={<MainButton icon="plus" to="/yangi">Yangi joy qo'shish</MainButton>}>
      {Object.entries(news).filter(([, { what }]) => what === 'gone').map(([uuid, { name }]) => (
        <Sun key={uuid} title={`${name} endi sizda emas`}>{GONE} Yozganlaringiz telefondan o'chirildi.</Sun>
      ))}
      <Haq />
      {first ? (
        <>
          <Part title="Borish kerak" side={`${items.length} ta joy`} />
          <First key={first.uuid} item={first} spot={spot} />
          <div className="-mt-1.5">
            {rest.map((item, place) => (
              <ListRow
                key={item.uuid}
                to={item.to}
                picture={pictureOf(item.kind)}
                title={item.name}
                note={item.note}
                last={place === rest.length - 1}
                side={item.place && <span className="text-note font-bold text-fg-muted">{wayText(spot, item.place)}</span>}
              />
            ))}
          </div>
        </>
      ) : data ? (
        <Nothing visited={visited} />
      ) : error ? null : (
        <Rows />
      )}
      {error && !data && <Failed words={sayRefusal(error)} onRetry={() => void refetch()} />}
    </Screen>
  );
}
