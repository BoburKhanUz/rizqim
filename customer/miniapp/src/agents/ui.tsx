import { useEffect, useId, useRef, type ComponentProps, type ReactNode } from 'react';
import { createPortal } from 'react-dom';
import { Link, NavLink, useLocation, useNavigate } from 'react-router-dom';
import { cx, keepTabInside, Skeleton, Spinner } from '@rizqim/ui';
import { useLabelScale } from '../components/navigation/useLabelScale';
import { BottomDock } from '../components/ui/BottomDock';
import { useKeyboard } from '../platform/hooks';
import { useBack } from './back';
import { Icon, TabIcon, type IconName } from './icons';
import { useDrafts } from './drafts/store';
import { useNet } from './net';
import type { Tone } from './words';

/* --------------------------------------------------------------------- buttons */

type PressProps = Omit<ComponentProps<'button'>, 'className'> & { icon?: IconName; busy?: boolean; to?: string; href?: string };

/** The ground of a black card. */
export const NIGHT = 'rounded-photo border border-night-line bg-night text-on-night';

const MAIN = 'flex min-h-14 w-full items-center justify-center gap-2.5 rounded-button px-4 py-2 text-center text-press font-extrabold active:scale-[0.98] transition-transform disabled:opacity-60';

/** The main button of a screen: it stands in the dock, above the keyboard. `ink`: it is not the work of that screen, and is black. */
export function MainButton({ icon, busy, children, to, href, ink, ...button }: PressProps & { ink?: boolean }) {
  const look = cx(MAIN, ink ? 'bg-ink text-on-ink' : 'bg-action text-on-action');
  const inside = (
    <>
      {busy ? <Spinner className="size-5" /> : icon && <Icon name={icon} size={20} width={2.4} />}
      {children}
    </>
  );
  if (to) return <Link to={to} className={look}>{inside}</Link>;
  if (href) return <a href={href} className={look}>{inside}</a>;
  return (
    <button type="button" {...button} disabled={button.disabled || busy} className={look}>
      {inside}
    </button>
  );
}

const SMALL = 'flex min-h-11.5 items-center justify-center gap-2 rounded-box px-4 py-2 text-center text-lead font-bold active:scale-[0.98] transition-transform disabled:opacity-60';

export function SmallButton({ icon, busy, children, to, href, soft, grow, ...button }: PressProps & { soft?: boolean; grow?: boolean }) {
  const look = cx(SMALL, soft ? 'bg-soft text-fg' : 'bg-ink text-on-ink', grow && 'flex-1');
  const inside = (
    <>
      {busy ? <Spinner className="size-4.5" /> : icon && <Icon name={icon} size={18} width={2.2} />}
      {children}
    </>
  );
  if (to) return <Link to={to} className={look}>{inside}</Link>;
  if (href) return <a href={href} className={look}>{inside}</a>;
  return (
    <button type="button" {...button} disabled={button.disabled || busy} className={look}>
      {inside}
    </button>
  );
}

/** A quiet action in words alone. */
export const TextButton = ({ underlined = true, ...button }: Omit<ComponentProps<'button'>, 'className'> & { underlined?: boolean }) => (
  <button type="button" {...button} className={cx('min-h-11 shrink-0 px-1 text-lead font-bold text-fg disabled:text-fg-muted', underlined && 'underline disabled:no-underline')} />
);

export function IconButton({ icon, label, size = 22, ...button }: { icon: IconName; label: string; size?: number } & Omit<ComponentProps<'button'>, 'className'>) {
  return (
    <button type="button" aria-label={label} {...button} className="grid size-11.5 shrink-0 place-items-center rounded-box bg-soft text-fg active:scale-95">
      <Icon name={icon} size={size} />
    </button>
  );
}

export const Chip = ({ on, children, ...button }: { on: boolean } & Omit<ComponentProps<'button'>, 'className'>) => (
  <button type="button" aria-pressed={on} {...button} className={cx('min-h-11 shrink-0 rounded-box px-3.5 py-2 text-lead font-bold', on ? 'bg-ink text-on-ink' : 'bg-soft text-fg')}>
    {children}
  </button>
);

/* ---------------------------------------------------------------------- screen */

const TABS = [
  { to: '/', icon: 'today', label: 'Bugun' },
  { to: '/joylar', icon: 'places', label: 'Joylarim' },
  { to: '/haqim', icon: 'pay', label: 'Haqim' },
  { to: '/yordam', icon: 'help', label: 'Yordam' },
] as const;

const Tabs = () => {
  const bar = useRef<HTMLElement>(null);
  useLabelScale(bar, useLocation().pathname);
  return (
    <nav ref={bar} aria-label="Bo'limlar" className="flex min-h-18 border-t border-line bg-page pb-[var(--rz-inset-bottom)]">
      {TABS.map(({ to, icon, label }) => (
        <NavLink key={to} to={to} end replace className={({ isActive }) => cx('flex min-w-0 flex-1 flex-col items-center gap-1 pt-2.25 pb-3.5', isActive ? 'font-extrabold text-tab-on' : 'font-semibold text-fg-muted [&>svg]:text-tab-off')}>
          <TabIcon name={icon} />
          <span data-tab-label className="max-w-full text-[length:calc(var(--text-footnote)*var(--rz-tab-scale,1))] leading-[1.23]">{label}</span>
        </NavLink>
      ))}
    </nav>
  );
};

/** Yellow: the connection is gone, and what is typed is safe. */
export function Offline({ words = 'Yozganlaringiz telefonda saqlandi.' }: { words?: string }) {
  const online = useNet((state) => state.online);
  if (online) return null;
  return (
    <section role="status" className="flex items-center gap-3 rounded-button bg-sun px-3.5 py-3.25 text-lead text-on-sun">
      <Icon name="offline" />
      <span className="flex-1">
        <b className="font-extrabold">Internet yo'q.</b> {words}
      </span>
    </section>
  );
}

interface ScreenProps {
  title: string;
  /** A page of a tab: the date, a count under its title. */
  sub?: ReactNode;
  /** Beside the title. */
  side?: ReactNode;
  /** Where the arrow and Telegram's own back lead; without it the screen is a tab's first page. */
  back?: string | (() => void);
  /** What stands at the bottom, above the keyboard. */
  foot?: ReactNode;
  gap?: string;
  offline?: string;
  children: ReactNode;
}

export function Screen({ title, sub, side, back, foot, gap = 'gap-3', offline, children }: ScreenProps) {
  const navigate = useNavigate();
  const { open: typing } = useKeyboard();
  const inner = back !== undefined;
  const goBack = () => {
    if (typeof back === 'string') navigate(back, { replace: true });
    else back?.();
  };
  useBack(inner ? goBack : undefined);
  useEffect(() => {
    window.scrollTo(0, 0);
  }, []);

  return (
    <div className="pt-inset px-inset">
      <div className="pb-dock mx-auto min-h-dvh max-w-md">
        {inner ? (
          <header className="flex min-h-15 items-center gap-1 py-1.5 pr-4 pl-1.5">
            <button type="button" aria-label="Orqaga" onClick={goBack} className="grid size-11.5 shrink-0 place-items-center">
              <Icon name="back" size={24} width={2.4} />
            </button>
            <h1 className="line-clamp-2 min-w-0 flex-1 text-main font-extrabold break-words">{title}</h1>
            {side}
          </header>
        ) : (
          <header className="flex items-center gap-3 px-4 pt-4.5 pb-3">
            <div className="min-w-0 flex-1">
              <h1 className="text-[28px] leading-8.5 font-extrabold tracking-[-0.5px]">{title}</h1>
              {sub && <p className="text-note text-fg-muted">{sub}</p>}
            </div>
            {side}
          </header>
        )}
        <main className={cx('flex flex-col px-4', gap)}>
          <Offline words={offline} />
          {children}
        </main>
      </div>
      <BottomDock withNav={!inner && !typing}>
        {foot && <div className={cx('bg-page px-4 pt-3', inner && !typing ? 'pb-6' : 'pb-3')}>{foot}</div>}
        {!inner && !typing && <Tabs />}
      </BottomDock>
    </div>
  );
}

/* ---------------------------------------------------------------- what it holds */

export const Part = ({ title, side }: { title: string; side?: ReactNode }) => (
  <div className="mt-2 flex items-baseline gap-3">
    <h2 className="flex-1 text-part font-extrabold">{title}</h2>
    {side && <span className="text-note font-semibold text-fg-muted">{side}</span>}
  </div>
);

export const Picture = ({ src, size = 48, ground = 'bg-soft' }: { src: string; size?: number; ground?: string }) => (
  <span className={cx('grid shrink-0 place-items-center overflow-hidden rounded-box', ground)} style={{ width: size, height: size }}>
    <img src={src} alt="" className="size-4/5 object-contain" />
  </span>
);

/** How much of what is needed there is. */
export const Bar = ({ label, have, need, look, track }: { label: string; have: number; need: number; look: string; track: string }) => (
  <div role="progressbar" aria-label={label} aria-valuenow={have} aria-valuemin={0} aria-valuemax={need} aria-valuetext={`${have} / ${need}`} className={cx('h-1.75 overflow-hidden rounded-full', track)}>
    <div className={cx('h-full rounded-full', look)} style={{ width: `${need > 0 ? Math.min(100, Math.max(0, (have / need) * 100)) : 100}%` }} />
  </div>
);

const TONES: Record<Tone, string> = { sun: 'bg-sun text-on-sun', bad: 'bg-danger-soft text-danger-soft-fg', good: 'bg-success-soft text-success-soft-fg', quiet: 'bg-quiet text-fg' };

export const Tag = ({ tone = 'quiet', children }: { tone?: Tone; children: ReactNode }) => (
  <span className={cx('shrink-0 rounded-[9px] px-2.25 py-0.75 text-caption leading-[1.42] font-bold', TONES[tone])}>{children}</span>
);

interface RowProps {
  picture?: string;
  title: string;
  note?: ReactNode;
  side?: ReactNode;
  to?: string;
  last?: boolean;
}

export function ListRow({ picture, title, note, side, to, last }: RowProps) {
  const look = cx('flex items-center gap-3 py-2.75', !last && 'border-b border-line');
  const inside = (
    <>
      {picture && <Picture src={picture} />}
      <span className="min-w-0 flex-1">
        <b className="block text-item font-bold break-words">{title}</b>
        {note && <span className={cx('text-note leading-[1.36] text-fg-muted', typeof note === 'string' ? 'line-clamp-2' : 'block')}>{note}</span>}
      </span>
      {side}
    </>
  );
  return to ? <Link to={to} className={look}>{inside}</Link> : <div className={look}>{inside}</div>;
}

/** A setting on one line: its name, its value, and a press to change it. */
export const ValueRow = ({ label, value, wrong, onClick }: { label: string; value: string; wrong?: boolean; onClick: () => void }) => (
  <button type="button" onClick={onClick} className="flex min-h-13.25 w-full items-center gap-2.5 border-b border-line py-2 text-left">
    <span className="flex min-w-0 flex-1 flex-wrap items-center gap-x-2.5">
      <span className="min-w-[min-content] flex-1 text-item">{label}</span>
      <b className={cx('text-item font-extrabold', wrong && 'text-danger')}>{value}</b>
    </span>
    <Icon name="right" size={18} className="text-fg-muted" />
  </button>
);

export const Sun = ({ title, children, side }: { title?: ReactNode; children?: ReactNode; side?: ReactNode }) => (
  <section className="flex items-center gap-3 rounded-button bg-sun p-3.5 text-lead leading-[1.47] text-on-sun">
    <div className="min-w-0 flex-1 break-words">
      {title && <b className="block font-extrabold">{title}</b>}
      {children}
    </div>
    {side}
  </section>
);

/** The place went to the office while it was still being changed (drafts/store.ts). */
export const Late = ({ uuid }: { uuid: string }) =>
  useDrafts((state) => state.news[uuid]?.what === 'late') ? <Sun title="Oxirgi o'zgarish yuborilmadi">Joy undan oldin tekshiruvga ketgan. Kerak bo'lsa, ofisga xabar bering.</Sun> : null;

export const Wrong = ({ children }: { children: ReactNode }) => (
  <p role="alert" className="rounded-field bg-danger-soft px-3.5 py-3 text-lead font-semibold text-danger-soft-fg">
    {children}
  </p>
);

/** It did not load: why, and the way on. */
export const Failed = ({ words, onRetry }: { words: string; onRetry: () => void }) => (
  <section role="alert" className="flex flex-col gap-3 rounded-button bg-soft p-3.5">
    <p className="text-lead">{words}</p>
    <SmallButton onClick={onRetry}>Qayta urinish</SmallButton>
  </section>
);

export const Rows = ({ count = 5 }: { count?: number }) => (
  <div aria-busy="true" role="status" aria-label="Yuklanmoqda">
    {Array.from({ length: count }, (_, place) => (
      <div key={place} className="flex items-center gap-3 border-b border-line py-2.75">
        <Skeleton className="size-12 rounded-box" />
        <div className="flex-1 space-y-2">
          <Skeleton className="h-4 w-1/2" />
          <Skeleton className="h-3.5 w-3/4" />
        </div>
      </div>
    ))}
  </div>
);

/* --------------------------------------------------------------------- typing */

const FIELD = 'flex min-h-13 items-center gap-2.5 rounded-field border-2 bg-soft px-3.5';

export const Label = ({ htmlFor, children }: { htmlFor?: string; children: ReactNode }) =>
  htmlFor ? (
    <label htmlFor={htmlFor} className="mb-1.5 block text-note leading-[1.29] font-bold">{children}</label>
  ) : (
    <div className="mb-2 text-note leading-[1.29] font-bold">{children}</div>
  );

type TypedProps = Omit<ComponentProps<'input'>, 'className' | 'prefix' | 'id'> & { label: string; wrong?: string | null; prefix?: string; side?: ReactNode };

export function TextField({ label, wrong, prefix, side, ...input }: TypedProps) {
  const id = useId();
  return (
    <div>
      <Label htmlFor={id}>{label}</Label>
      <div className={cx(FIELD, wrong ? 'border-danger' : 'border-transparent focus-within:border-action')}>
        {prefix && <span aria-hidden="true" className="text-press font-bold text-fg-muted">{prefix}</span>}
        <input
          id={id}
          autoComplete="off"
          aria-invalid={wrong ? true : undefined}
          aria-describedby={wrong ? `${id}-wrong` : undefined}
          {...input}
          className="min-h-12 min-w-0 flex-1 bg-transparent text-press font-bold text-fg outline-none placeholder:font-medium placeholder:text-fg-muted"
        />
        {side}
      </div>
      {wrong && <p id={`${id}-wrong`} role="alert" className="mt-1.5 text-note font-semibold text-danger">{wrong}</p>}
    </div>
  );
}

export function TextArea({ label, wrong, ...area }: Omit<ComponentProps<'textarea'>, 'className' | 'id'> & { label: string; wrong?: string | null }) {
  const id = useId();
  return (
    <div>
      <Label htmlFor={id}>{label}</Label>
      <textarea
        id={id}
        rows={3}
        aria-invalid={wrong ? true : undefined}
        aria-describedby={wrong ? `${id}-wrong` : undefined}
        {...area}
        className={cx('block min-h-26 w-full resize-none rounded-button border-2 bg-soft px-3 py-2.5 text-item leading-[1.44] text-fg outline-none', wrong ? 'border-danger' : 'border-transparent focus:border-action')}
      />
      {wrong && <p id={`${id}-wrong`} role="alert" className="mt-1.5 text-note font-semibold text-danger">{wrong}</p>}
    </div>
  );
}

export function SelectField({ label, wrong, picture, children, ...select }: Omit<ComponentProps<'select'>, 'className' | 'id'> & { label: string; wrong?: string | null; picture?: string }) {
  const id = useId();
  return (
    <div>
      <Label htmlFor={id}>{label}</Label>
      <div className={cx(FIELD, 'relative', picture && 'py-1.5 pl-1.5', wrong ? 'border-danger' : 'border-transparent focus-within:border-action')}>
        {picture && <Picture src={picture} size={46} ground="bg-surface" />}
        <select id={id} aria-invalid={wrong ? true : undefined} {...select} className="min-h-12 min-w-0 flex-1 appearance-none bg-transparent pr-7 text-press font-bold text-fg outline-none">
          {children}
        </select>
        <Icon name="right" size={18} className="pointer-events-none absolute right-3.5 rotate-90 text-fg-muted" />
      </div>
      {wrong && <p role="alert" className="mt-1.5 text-note font-semibold text-danger">{wrong}</p>}
    </div>
  );
}

/** Slides up from the bottom and stands on the keyboard. Escape, the cross and a press beside it close it. */
export function Sheet({ title, onClose, foot, children }: { title: string; onClose: () => void; foot?: ReactNode; children: ReactNode }) {
  const titleId = useId();
  const panel = useRef<HTMLDivElement>(null);
  const close = useRef(onClose);
  useBack(onClose);
  useEffect(() => {
    close.current = onClose;
  });
  useEffect(() => {
    const before = document.activeElement as HTMLElement | null;
    const element = panel.current!;
    (element.querySelector<HTMLElement>('[data-first]') ?? element).focus();
    const overflow = document.body.style.overflow;
    document.body.style.overflow = 'hidden';
    const onKey = (event: KeyboardEvent) => {
      if (event.key === 'Escape') close.current();
      keepTabInside(event, element);
    };
    document.addEventListener('keydown', onKey);
    return () => {
      document.removeEventListener('keydown', onKey);
      document.body.style.overflow = overflow;
      before?.focus?.();
    };
  }, []);
  return createPortal(
    <div className="fixed inset-x-0 top-0 bottom-[var(--rz-keyboard,0px)] z-[120] flex animate-fade-in items-end justify-center bg-scrim pt-[calc(var(--rz-inset-top)+12px)]" onClick={(event) => event.target === event.currentTarget && onClose()}>
      <div ref={panel} role="dialog" aria-modal="true" aria-labelledby={titleId} tabIndex={-1} className="flex max-h-full w-full max-w-md animate-slide-up flex-col rounded-t-panel bg-surface text-fg outline-none">
        <div className="flex items-center gap-2 pt-3.5 pr-2 pl-4">
          <h2 id={titleId} className="min-w-0 flex-1 text-heading font-extrabold">{title}</h2>
          <button type="button" aria-label="Yopish" onClick={onClose} className="grid size-11.5 place-items-center">
            <Icon name="close" />
          </button>
        </div>
        <div className="flex min-h-0 flex-1 flex-col gap-4 overflow-y-auto px-4 pt-2 pb-2">{children}</div>
        {foot && <div data-press-guard="" className="px-4 pt-2 pb-[calc(var(--rz-inset-bottom)+16px)]">{foot}</div>}
      </div>
    </div>,
    document.body,
  );
}
