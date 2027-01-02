import type { ReactNode } from 'react';
import storefront from '../../pictures/storefront.webp';
import { platform } from '../../platform';
import { useSession } from '../session';
import { MainButton } from '../ui';
import { Skeleton } from '@rizqim/ui';

const BOT = import.meta.env.VITE_AGENTS_BOT_USERNAME || 'RizqimAgentBot';

/** Before the app opens: signing in is Telegram's launch itself, so there is a button only where something went wrong. */
export function Entry() {
  const { phase, message, consent, final, busy, enter } = useSession();
  const again = <MainButton busy={busy} onClick={() => void enter()}>Qayta urinish</MainButton>;

  if (phase === 'consent' && consent) {
    return (
      <Page
        title="Shaxsiy ma'lumotlaringiz"
        foot={<MainButton busy={busy} onClick={() => void enter(consent.version)}>Roziman, davom etish</MainButton>}
      >
        <p className="text-left whitespace-pre-line">{consent.text}</p>
        {message && <p role="alert" className="mt-3 text-note font-semibold text-danger">{message}</p>}
      </Page>
    );
  }
  if (phase === 'outside') {
    return (
      <Page foot={<><MainButton onClick={() => platform.openExternal(`https://t.me/${BOT}`)}>Telegram orqali kirish</MainButton><Caption /></>}>
        Bu ilova Telegram ichida ochiladi. Tugmani bosing, botda "Ochish"ni tanlang.
      </Page>
    );
  }
  if (phase === 'off') return <Page foot={again}>Hozircha yopiq. Ochilganda ofis sizga xabar beradi.</Page>;
  if (phase === 'refused') return <Page foot={<>{!final && again}<Caption /></>}><span role="alert">{message}</span></Page>;
  if (phase === 'offline') return <Page foot={again}><span role="alert">{message}</span></Page>;
  return (
    <Page foot={<div className="pb-2 text-center text-note text-fg-muted" role="status">Ochilmoqda</div>}>
      Restoranlarni ulang va yonida turing.
      <span aria-hidden="true" className="mt-6 flex flex-col items-center gap-2"><Skeleton className="h-4 w-40" /><Skeleton className="h-4 w-28" /></span>
    </Page>
  );
}

const Caption = () => <p className="pt-3 text-center text-note text-fg-muted">Faqat RIZQIM taklif qilgan agentlar kira oladi</p>;

const Page = ({ title = 'RIZQIM Agents', foot, children }: { title?: string; foot: ReactNode; children: ReactNode }) => (
  <main className="pt-inset mx-auto flex min-h-dvh max-w-md flex-col">
    <div className="flex flex-1 flex-col items-center px-7 pt-[clamp(32px,12.8dvh,108px)] text-center">
      <img src={storefront} alt="" className="h-auto w-75 max-w-full" />
      <h1 className="mt-8.5 text-[32px] leading-9.5 font-extrabold tracking-[-0.6px]">{title}</h1>
      <div className="mt-3 text-press leading-[1.47] text-fg-muted">{children}</div>
    </div>
    <div className="sticky bottom-0 bg-page px-4 pt-3 pb-[calc(var(--rz-inset-bottom)+24px)]">{foot}</div>
  </main>
);
