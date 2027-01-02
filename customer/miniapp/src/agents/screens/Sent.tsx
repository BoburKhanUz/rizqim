import type { ReactNode } from 'react';
import { Link, Navigate, useParams } from 'react-router-dom';
import { cx, Skeleton } from '@rizqim/ui';
import storefront from '../../pictures/storefront.webp';
import { sayRefusal } from '../api';
import { usePlace } from '../data';
import { useDrafts } from '../drafts/store';
import { Icon } from '../icons';
import { useMe } from '../session';
import { Failed, Late, MainButton, Screen } from '../ui';

function Mark({ title, note, state, last }: { title: string; note: ReactNode; state: 'done' | 'now' | 'later'; last?: boolean }) {
  return (
    <li className="flex gap-3.5" aria-current={state === 'now' ? 'step' : undefined}>
      <span className="flex flex-col items-center">
        <span className={cx('grid size-7 place-items-center rounded-full', state === 'done' ? 'bg-success text-on-success' : state === 'now' ? 'bg-action text-on-action' : 'bg-quiet')}>
          {state !== 'later' && <Icon name={state === 'done' ? 'ok' : 'clock'} size={16} width={state === 'done' ? 3 : 2} />}
        </span>
        {!last && <span className="min-h-4.5 w-0.5 flex-1 bg-line" />}
      </span>
      <span className="min-w-0 flex-1 pb-3.5">
        <b className="block text-item leading-[1.69] font-extrabold">{title}</b>
        <span className="block text-note text-fg-muted">{note}</span>
      </span>
    </li>
  );
}

/** The place has gone to the office, or goes there by itself when the internet is back. */
export function Sent() {
  const { uuid = '' } = useParams();
  const draft = useDrafts((state) => state.drafts[uuid]);
  const { data, error, refetch } = usePlace(uuid);
  const { texts } = useMe();
  const waits = draft?.submit !== undefined;
  const name = draft?.fields.name ?? data?.name;

  // The server refused after all, or the office has answered already: the place says what is next
  if (draft && !waits) return <Navigate to={`/joylar/${uuid}/4`} replace />;
  if (data && !draft && data.step !== 'in_review') return <Navigate to={`/joylar/${uuid}`} replace />;
  if (!name) {
    return (
      <Screen title="" back="/">
        {error ? <Failed words={sayRefusal(error)} onRetry={() => void refetch()} /> : <Skeleton className="h-60 w-full rounded-button" />}
      </Screen>
    );
  }
  return (
    <Screen
      title=""
      back="/"
      offline="Internet kelganda o'zi yuboriladi."
      foot={
        <>
          <MainButton icon="plus" to="/yangi">Yana joy qo'shish</MainButton>
          <div className="mt-1 flex justify-center"><Link to="/" replace className="grid min-h-12.5 place-items-center px-4 text-item font-bold">Bugunga qaytish</Link></div>
        </>
      }
    >
      <div className="flex flex-col items-center px-2 text-center">
        <img src={storefront} alt="" className="-mt-2 h-41.5 w-59" />
        <h2 role="status" className="mt-5.5 text-[26px] leading-8 font-extrabold break-words">{waits ? `${name} saqlandi` : `${name} yuborildi`}</h2>
        <p className="mt-1.5 text-item text-fg-muted">{waits ? 'Internet kelganda yuboriladi.' : 'Javob shu yerga va Telegramga keladi.'}</p>
      </div>
      <Late uuid={uuid} />
      <ol className="px-3 pt-4">
        <Mark state="done" title="Ma'lumot kiritildi" note="Rozilik, menyu, ish vaqti" />
        <Mark state={waits ? 'later' : 'now'} title={waits ? 'RIZQIM tekshiradi' : 'RIZQIM tekshiryapti'} note="Restoran egasiga qo'ng'iroq qiladi" />
        <Mark state="later" title="Joyga borib ochasiz" note="Xodimni o'rgatasiz, sinov buyurtma qilasiz" last={!texts.pay_text} />
        {texts.pay_text && <Mark state="later" title="Haqingiz yoziladi" note={texts.pay_text} last />}
      </ol>
    </Screen>
  );
}
