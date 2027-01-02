import { useRef, useState, type ChangeEvent, type ReactNode } from 'react';
import { Navigate, useParams } from 'react-router-dom';
import { cx, Skeleton, Spinner } from '@rizqim/ui';
import { useSecondsUntil } from '../../features/signin/useSecondsUntil';
import { newIdempotencyKey } from '../../lib/idempotency';
import { platform } from '../../platform';
import { call, isReason, sayRefusal, type Checks, type Place, type TestOrder } from '../api';
import { queries, told, usePlace } from '../data';
import { takePhoto, usePhoto } from '../drafts/store';
import { Icon } from '../icons';
import { useNet } from '../net';
import { useMe } from '../session';
import { Failed, MainButton, Screen, Sun, Tag, Wrong } from '../ui';

const ASK_MS = 3_000;

function Check({ done, title, note, side, onClick }: { done: boolean; title: string; note: ReactNode; side?: ReactNode; onClick?: () => void }) {
  const inside = (
    <>
      <span className={cx('grid size-7.5 shrink-0 place-items-center rounded-[10px] border-2', done ? 'border-success bg-success text-on-success' : 'border-edge bg-page')}>{done && <Icon name="ok" size={18} width={3} />}</span>
      <span className="min-w-0 flex-1 text-left">
        <b className="block text-item leading-[1.31] font-bold">{title}</b>
        <span className="block text-note leading-[1.36] text-fg-muted">{note}</span>
      </span>
    </>
  );
  return (
    <li className="flex items-center gap-3 rounded-button bg-soft p-3.5">
      {onClick ? (
        <button type="button" role="checkbox" aria-checked={done} aria-label={title} onClick={onClick} className="flex min-w-0 flex-1 items-center gap-3">{inside}</button>
      ) : (
        <div className="flex min-w-0 flex-1 items-center gap-3">{inside}</div>
      )}
      {side}
    </li>
  );
}

/** The place stands at the agent's side: the four things, then it is opened to the customers. */
export function Opening() {
  const { uuid = '' } = useParams();
  const online = useNet((state) => state.online);
  const { texts } = useMe();
  const { data: place, error, refetch } = usePlace(uuid, (it) => (it?.checks?.test_order.state === 'waiting' ? ASK_MS : it?.step === 'approved' && !it.checks?.alarm.done ? 4 * ASK_MS : false));
  const stand = usePhoto(uuid, 'stand');
  const [busy, setBusy] = useState<'trained' | 'test' | 'open' | 'stand' | null>(null);
  const [wrong, setWrong] = useState<string | null>(null);
  const [opened, setOpened] = useState(false);
  const file = useRef<HTMLInputElement>(null);
  const openKey = useRef(newIdempotencyKey());
  const checks = place?.checks;
  const left = useSecondsUntil(checks?.test_order.expires_at ? Date.parse(checks.test_order.expires_at) : 0);

  if (place && place.step !== 'approved') return <Navigate to={`/joylar/${uuid}`} replace state={{ opened }} />;
  if (!place || !checks) {
    return (
      <Screen title="" back="/">
        {error ? <Failed words={sayRefusal(error)} onRetry={() => void refetch()} /> : [0, 1, 2, 3].map((key) => <Skeleton key={key} className="h-19 w-full rounded-button" />)}
      </Screen>
    );
  }

  const put = (changes: Partial<Checks>) => {
    queries.setQueryData<Place>(['place', uuid], (now) => (now?.checks ? { ...now, checks: { ...now.checks, ...changes } } : now));
  };
  const act = async (what: NonNullable<typeof busy>, request: () => Promise<void>) => {
    setBusy(what);
    setWrong(null);
    try {
      await request();
    } catch (problem) {
      platform.haptic('error');
      setWrong(sayRefusal(problem));
      if (isReason(problem, 'test_running', 'checks_missing', 'already_open', 'not_approved')) void refetch();
    } finally {
      setBusy(null);
    }
  };
  const trained = () => act('trained', async () => put(await call<Checks>('POST', `/places/${uuid}/checks`, { body: { staff_trained: !checks.staff_trained.done } })));
  const test = () =>
    act('test', async () => {
      put({ test_order: await call<TestOrder>('POST', `/places/${uuid}/test-order`, { key: newIdempotencyKey() }) });
      platform.haptic('success');
    });
  const openPlace = () =>
    act('open', async () => {
      const now = await call<Place>('POST', `/places/${uuid}/open`, { key: openKey.current });
      setOpened(true);
      told(now);
      platform.haptic('success');
    });
  const onFile = async ({ target }: ChangeEvent<HTMLInputElement>) => {
    const taken = target.files?.[0];
    target.value = '';
    if (!taken) return;
    setBusy('stand');
    await takePhoto(uuid, 'stand', taken);
    setBusy(null);
  };

  const order = checks.test_order;
  const waiting = order.state === 'waiting' && left > 0;
  const testNote =
    order.state === 'passed' ? 'Xodim qabul qildi' : waiting ? `Xodim qabul qilishini kutyapmiz, ${Math.floor(left / 60)}:${String(left % 60).padStart(2, '0')}` : order.state === 'none' ? 'Birga yuborasiz, xodim qabul qiladi' : 'Qabul qilinmadi. Xodim telefonini tekshirib, qayta yuboring';
  const standDone = checks.stand.done || Boolean(stand?.waiting);
  const ready = checks.can_open && order.state === 'passed';
  return (
    <Screen
      title={place.name}
      back="/"
      side={<Tag tone="good">Tekshiruvdan o'tdi</Tag>}
      foot={
        ready ? (
          <MainButton busy={busy === 'open'} disabled={!online} onClick={() => void openPlace()}>{online ? 'Joyni ochish' : 'Ochish uchun internet kerak'}</MainButton>
        ) : order.state === 'passed' ? (
          <MainButton disabled>Qolganini belgilang</MainButton>
        ) : (
          <MainButton busy={busy === 'test' || waiting} disabled={!online} onClick={() => void test()}>
            {!online ? 'Sinov uchun internet kerak' : waiting ? 'Javob kutilmoqda' : order.state === 'none' ? 'Sinov buyurtma yuborish' : 'Sinovni qayta yuborish'}
          </MainButton>
        )
      }
    >
      <div>
        <h2 className="text-step font-extrabold">Joyni ochamiz</h2>
        <p className="text-lead text-fg-muted">To'rttasi ham bo'lsa, joy mijozlarga ko'rinadi.</p>
      </div>
      {wrong && <Wrong>{wrong}</Wrong>}
      <ul className="flex flex-col gap-3">
        <Check done={checks.staff_trained.done} title="Xodim qabul qilishni o'rgandi" note={checks.staff_trained.done ? (checks.alarm.staff_name ?? 'Belgilandi') : "Buyurtmani qabul qilib ko'rsating, keyin belgilang"} onClick={() => void trained()} side={busy === 'trained' && <Spinner className="size-5" />} />
        <Check done={checks.alarm.done} title="Buyurtma ovozi yoqilgan" note={checks.alarm.done ? 'Buyurtma xodimga yetib boradi' : 'Xodim telefonida: Hamkor ilovasida "Signalni sinash"ni bosing'} />
        <Check
          done={standDone}
          title="QR stend qo'yildi"
          note={stand?.refused ?? (stand?.waiting ? 'Rasm telefonda saqlandi, yuborilmoqda' : checks.stand.done ? "Kassa yonida, mijozga ko'rinadi" : "Kassa yoniga qo'yib, suratga oling")}
          side={
            <>
              <input ref={file} type="file" accept="image/*" capture="environment" aria-label="QR stend rasmi" onChange={(event) => void onFile(event)} className="hidden" />
              <button type="button" aria-label={standDone ? 'QR stendni qayta suratga olish' : 'QR stendni suratga olish'} disabled={busy === 'stand'} onClick={() => file.current?.click()} className="grid size-11.5 shrink-0 place-items-center rounded-[12px] bg-quiet text-fg">
                {busy === 'stand' ? <Spinner className="size-5" /> : <Icon name="camera" size={20} />}
              </button>
            </>
          }
        />
        <Check done={order.state === 'passed'} title="Sinov buyurtma o'tdi" note={<span role="status">{testNote}</span>} />
      </ul>
      <Sun title="Ochilgach nima bo'ladi?">
        {texts.pay_text ?? "Joy mijozlarga ko'rinadi, buyurtmalar to'g'ri xodimning telefoniga tushadi."} Sinov buyurtma hisobga kirmaydi.
      </Sun>
    </Screen>
  );
}
