import { useState, type ReactNode } from 'react';
import { useLocation, useNavigate, useParams } from 'react-router-dom';
import { Skeleton } from '@rizqim/ui';
import { mapRouteUrl } from '../../lib/openMap';
import { platform } from '../../platform';
import { call, sayRefusal, type Place } from '../api';
import { told, usePlace } from '../data';
import { drop, useDrafts } from '../drafts/store';
import { Icon, type IconName } from '../icons';
import { useMe } from '../session';
import { Failed, Late, ListRow, MainButton, Part, Picture, Screen, Sheet, SmallButton, Sun, Tag, TextButton, TextField, Wrong } from '../ui';
import { dayText, GONE, monthText, number, openingText, pictureOf, STEP_TONE, sum, today, untilText } from '../words';

const TILE = 'flex min-h-18 flex-1 flex-col items-center justify-center gap-1.5 rounded-button bg-soft px-2 py-2 text-center text-note leading-[1.29] font-bold';

const Tile = ({ icon, href, onClick, children }: { icon: IconName; href?: string; onClick?: () => void; children: ReactNode }) => {
  const inside = <><Icon name={icon} />{children}</>;
  return href ? <a href={href} className={TILE}>{inside}</a> : <button type="button" onClick={onClick} className={TILE}>{inside}</button>;
};

const since = (place: Place): string => {
  const opened = place.events.find(({ kind }) => kind === 'opened');
  return opened ? `${dayText(opened.at)}da ochilgan` : `${dayText(place.created_at)}da qo'shilgan`;
};

/** What the place has brought its agent this month, and how far the pay for opening it is. */
function Earned({ pay }: { pay: NonNullable<Place['pay']> }) {
  const now = today();
  const [opening, more] = openingText(pay.opening);
  const any = pay.orders !== 0 || Number(pay.sum) !== 0;
  return (
    <section className="rounded-button bg-soft p-3.5">
      {any && (
        <>
          <p className="text-note text-fg-muted">{monthText(now.slice(0, 7), now)}, {Number(now.slice(8))} kun</p>
          <dl className="mt-1 mb-3 flex flex-wrap gap-x-3 gap-y-1 border-b border-line pb-3">
            {[[`${number(pay.orders)} ta`, 'buyurtma'], [sum(pay.sum), 'sizning haqingiz']].map(([value, name]) => (
              <div key={name} className="flex min-w-[min-content] flex-1 flex-col-reverse justify-end">
                <dt className="text-note text-fg-muted">{name}</dt>
                <dd className="text-step font-extrabold tracking-[-0.3px]">{value}</dd>
              </div>
            ))}
          </dl>
        </>
      )}
      <p className="text-note text-fg-muted">Ochilgan joy haqi</p>
      <p className="text-item font-bold">{opening}</p>
      {more && <p className="mt-0.5 text-note text-fg-muted">{more}</p>}
    </section>
  );
}

/** What the page says above all else, by the step. */
function Said({ place, minDishes, opened }: { place: Place; minDishes: number | null; opened: boolean }) {
  if (place.step === 'returned') return <Sun title="RIZQIM qaytardi">{place.return_reason ?? "To'g'rilab, qayta yuboring."}</Sun>;
  if (place.step === 'lead') return <Sun title={place.contacted ? "Bog'landingiz" : "Saytdan ariza, bugun bog'laning"}>{place.contacted ? "Endi joyga borib, ma'lumotini to'ldiring." : "Restoran egasi o'zi ulanmoqchi. Qo'ng'iroq qilib, kunini kelishing."}</Sun>;
  if (place.step === 'in_review') return <Sun title="RIZQIM tekshiryapti">Restoran egasiga qo'ng'iroq qiladi. Javob Telegramga keladi.</Sun>;
  if (place.step === 'agreed' && place.reserved_until) return <Sun title="Rozilik olingan">{`Joy sizga ${untilText(place.reserved_until)} band. Shungacha tekshirishga yuboring.`}</Sun>;
  if (place.step === 'open' && opened) return <Sun title="Joy ochildi">Endi mijozlarga ko'rinadi va buyurtma qabul qiladi.</Sun>;
  if (place.step === 'open' && minDishes !== null && place.menu.length < minDishes) return <Sun title={`Menyuda ${place.menu.length} ta taom`}>{`Kamida ${minDishes} ta bo'lsin. Restoran egasi taomni Hamkor panelida qo'shadi.`}</Sun>;
  if (place.step === 'released') return <Sun title={place.step_label}>Bu joy endi sizda emas.</Sun>;
  return null;
}

export function PlacePage() {
  const { uuid = '' } = useParams();
  const navigate = useNavigate();
  const { state } = useLocation() as { state: { opened?: boolean } | null };
  const { texts } = useMe();
  const { data: place, error, refetch } = usePlace(uuid);
  const local = useDrafts((drafts) => drafts.drafts[uuid]);
  const gone = useDrafts((drafts) => drafts.news[uuid]?.what === 'gone');
  const [leaving, setLeaving] = useState(false);
  const [busy, setBusy] = useState<string | null>(null);
  const [wrong, setWrong] = useState<string | null>(null);

  const act = async (path: string, body?: unknown): Promise<boolean> => {
    setBusy(path);
    setWrong(null);
    try {
      told(await call<Place>('POST', `/places/${uuid}/${path}`, { body }));
      platform.haptic('success');
      return true;
    } catch (problem) {
      platform.haptic('error');
      setWrong(sayRefusal(problem));
      return false;
    } finally {
      setBusy(null);
    }
  };

  if (!place) {
    return (
      <Screen title="" back="/joylar">
        {error ? (
          <Failed words={gone ? GONE : sayRefusal(error)} onRetry={() => void refetch()} />
        ) : local?.version === null ? (
          <Failed words="Bu joy hali faqat telefonda saqlangan." onRetry={() => void refetch()} />
        ) : (
          <>
            <div className="flex gap-3.5"><Skeleton className="size-17 rounded-box" /><div className="flex-1 space-y-2"><Skeleton className="h-7 w-2/3" /><Skeleton className="h-4 w-1/2" /></div></div>
            <Skeleton className="h-18 w-full rounded-button" />
          </>
        )}
      </Screen>
    );
  }

  const route = mapRouteUrl(place.lat, place.lng);
  const foot =
    place.step === 'approved' ? <MainButton to={`/joylar/${uuid}/ochish`}>Joyni ochish</MainButton>
    : place.step === 'lead' && !place.contacted ? <MainButton busy={busy === 'contacted'} onClick={() => void act('contacted')}>Bog'landim</MainButton>
    : place.editable ? <MainButton to={`/joylar/${uuid}/davom`}>{place.step === 'returned' ? "To'g'rilash" : place.step === 'lead' ? "Ma'lumotini to'ldirish" : 'Davom ettirish'}</MainButton>
    : undefined;
  return (
    <Screen title="" back="/joylar" side={<Tag tone={STEP_TONE[place.step]}>{place.step === 'open' ? 'Ishlayapti' : place.step_label}</Tag>} foot={foot}>
      <div className="flex items-center gap-3.5">
        <Picture src={pictureOf(place.kind)} size={68} />
        <div className="min-w-0 flex-1">
          <h2 className="text-step font-extrabold break-words">{place.name}</h2>
          <p className="text-lead text-fg-muted">{since(place)}</p>
          {(place.address || place.district) && <p className="text-lead text-fg-muted">{place.address ?? place.district?.name}</p>}
        </div>
      </div>
      {(place.call_phone || route) && (
        <div className="flex gap-2">
          {place.call_phone && <Tile icon="phone" href={`tel:${place.call_phone}`}>Qo'ng'iroq</Tile>}
          {route && <Tile icon="route" onClick={() => platform.openExternal(route)}>Yo'l</Tile>}
        </div>
      )}
      {wrong && !leaving && <Wrong>{wrong}</Wrong>}
      <Late uuid={uuid} />
      <Said place={place} minDishes={texts.min_dishes} opened={state?.opened === true} />
      {place.step === 'open' && place.pay && <Earned pay={place.pay} />}
      <Part title="Tarix" />
      <div className="-mt-1.5">
        {[...place.events].reverse().map(({ kind, label, at }, index) => (
          <ListRow key={`${kind}-${at}-${index}`} title={label} note={dayText(at)} last={index === place.events.length - 1} />
        ))}
      </div>
      {place.step === 'open' && (
        <button type="button" disabled={place.pos_wanted || busy !== null} onClick={() => void act('pos-wanted')} className="flex items-center gap-3 rounded-button border border-line p-3.5 text-left">
          <Icon name="pos" size={24} />
          <span className="min-w-0 flex-1">
            <b className="block text-item leading-[1.31] font-bold">{place.pos_wanted ? "RIZQIM POS so'raldi" : 'RIZQIM POS kerakmi?'}</b>
            <span className="block text-note text-fg-muted">{place.pos_wanted ? "RIZQIM restoran bilan bog'lanadi" : "Qiziqsa belgilang, RIZQIM bog'lanadi"}</span>
          </span>
          <Icon name={place.pos_wanted ? 'ok' : 'right'} size={20} className="text-fg-muted" />
        </button>
      )}
      {place.editable && <div className="text-center"><TextButton onClick={() => setLeaving(true)}>Bu joydan voz kechish</TextButton></div>}
      {leaving && (
        <LeaveSheet
          busy={busy === 'give-up'}
          wrong={wrong}
          onClose={() => { setLeaving(false); setWrong(null); }}
          onLeave={async (reason) => {
            if (!(await act('give-up', { reason }))) return;
            drop(uuid);
            navigate('/joylar', { replace: true });
          }}
        />
      )}
    </Screen>
  );
}

function LeaveSheet({ busy, wrong, onClose, onLeave }: { busy: boolean; wrong: string | null; onClose: () => void; onLeave: (reason: string) => void }) {
  const [reason, setReason] = useState('');
  const [empty, setEmpty] = useState(false);
  return (
    <Sheet title="Joydan voz kechasizmi?" onClose={onClose}>
      <p className="text-item text-fg-muted">Joy ro'yxatingizdan chiqadi, uni boshqa agent ulashi mumkin bo'ladi.</p>
      <TextField data-first="" label="Sababi" placeholder="Masalan: restoran egasi fikridan qaytdi" value={reason} maxLength={250} wrong={empty ? 'Sababini yozing.' : wrong} onChange={({ target }) => { setReason(target.value); setEmpty(false); }} />
      <div className="flex gap-2 pb-[calc(var(--rz-inset-bottom)+16px)]">
        <SmallButton soft grow onClick={onClose}>Qolsin</SmallButton>
        <SmallButton grow busy={busy} onClick={() => (reason.trim() === '' ? setEmpty(true) : onLeave(reason.trim()))}>Voz kechish</SmallButton>
      </div>
    </Sheet>
  );
}

