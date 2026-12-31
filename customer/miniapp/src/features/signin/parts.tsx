// What the sign-in screens and the screens before the app are made of. They fit 360x640 with 130% text and scroll when they
// do not. While the keyboard is open what is not needed to type goes, and the main button stands above it (ActionBar).
import { Fragment, useEffect, useId, useRef, useState, type ReactNode } from 'react';
import { createPortal } from 'react-dom';
import { ArrowLeft, Bell, Clock, MessageSquare, Phone, User, type LucideIcon } from 'lucide-react';
import { RoundButton, ShopButton } from '../../components/look';
import { cx } from '../../components/ui';
import { signinTexts, type SigninText } from '../../i18n/extra/signin';
import { useBackLayer } from '../../platform/hooks';
import { useLanguageStore, type Language } from '../../store/languageStore';
import { useTyping } from './useTyping';

/** Clear of the status bar, of the "no connection" line and of side cut-outs. */
const INSET = 'pt-[var(--rz-page-top)] pr-[var(--rz-inset-right)] pl-[var(--rz-inset-left)]';

interface ScreenProps {
  title: string;
  text?: ReactNode;
  /** The arrow at the top. Left out: there is no way back from here. */
  onBack?: () => void;
  busy?: boolean;
  /** "I cannot get in", at the top on the right. */
  help?: ReactNode;
  /** A drawing on a soft ground above the title. */
  icon?: LucideIcon;
  /** The same in the middle of the screen, with the words centred: the screens that stand in place of the app. */
  mark?: ReactNode;
  children?: ReactNode;
  footer?: ReactNode;
  /** An <ActionBar>: last, so that its room is left at the end of the page. */
  bar?: ReactNode;
  /** A new step: a screen reader starts from its title. Not where a field takes the focus. */
  focusTitle?: boolean;
}

export function Screen({ title, text, onBack, busy = false, help, icon: Icon, mark, children, footer, bar, focusTitle = false }: ScreenProps) {
  const t = signinTexts.use();
  const { typing, tight } = useTyping();
  const heading = useRef<HTMLHeadingElement>(null);
  useEffect(() => {
    if (focusTitle) heading.current?.focus();
  }, [focusTitle, title]);
  const top = Boolean(onBack || help);

  return (
    <main className={cx('mx-auto flex min-h-dvh w-full max-w-md flex-col', INSET)}>
      {top && (
        <div className="flex items-center justify-between gap-3 px-3 pt-3">
          {onBack ? <RoundButton icon={ArrowLeft} label={t('back')} onClick={onBack} disabled={busy} /> : <span className="h-11" />}
          {help && <div className="min-w-0 pr-2">{help}</div>}
        </div>
      )}
      <div className={cx('flex flex-1 flex-col', mark ? 'px-7 pt-[clamp(16px,11dvh,94px)] text-center' : cx('px-5', tight ? (top ? 'pt-0' : 'pt-3') : typing ? 'pt-1.5' : top ? 'pt-3.5' : 'pt-9'))}>
        {mark && <div className="mb-7.5 flex justify-center">{mark}</div>}
        {Icon && (
          <span className="mb-5.5 flex size-19 items-center justify-center rounded-[26px] bg-soft text-fg">
            <Icon aria-hidden="true" className="size-9" />
          </span>
        )}
        <h1 ref={heading} tabIndex={-1} className={cx('font-extrabold break-words text-fg outline-none', tight ? 'text-heading' : 'text-hero')}>
          {title}
        </h1>
        {text && <div className={cx('text-item break-words text-fg-muted', tight ? 'mt-1' : 'mt-2 leading-6')}>{text}</div>}
        {children && <div className={cx('flex flex-col gap-5', tight ? 'mt-2.5' : typing ? 'mt-4.5' : 'mt-6.5')}>{children}</div>}
        {footer && <div className="mt-auto flex flex-col gap-3 pt-5 pb-[calc(var(--rz-inset-bottom)+20px)]">{footer}</div>}
      </div>
      {bar}
    </main>
  );
}

const LANGUAGES: readonly { code: Language; name: string }[] = [
  { code: 'uz', name: "O'zbekcha" },
  { code: 'ru', name: 'Русский' },
  { code: 'en', name: 'English' },
];

/** Each language by its own name: readable whatever language is on. */
export function LanguageSwitch({ className }: { className?: string }) {
  const t = signinTexts.use();
  const { language, setLanguage } = useLanguageStore();
  return (
    <div role="group" aria-label={t('language')} className={cx('flex flex-col items-start text-note', className)}>
      {LANGUAGES.map(({ code, name }) => (
        <button
          key={code}
          type="button"
          lang={code}
          aria-pressed={language === code}
          onClick={() => setLanguage(code)}
          className={cx(
            'min-h-11 cursor-pointer text-left focus-visible:outline-2 focus-visible:outline-brand',
            language === code ? 'font-extrabold underline underline-offset-5' : 'font-semibold',
          )}
        >
          {name}
        </button>
      ))}
    </div>
  );
}

type Hint = 'helpNumber' | 'helpSms' | 'helpLimit' | 'helpApproval' | 'helpAccount';
const HINT_ICONS: Record<Hint, LucideIcon> = { helpNumber: Phone, helpSms: MessageSquare, helpLimit: Clock, helpApproval: Bell, helpAccount: User };

interface HelpProps {
  hints: readonly Hint[];
  supportUrl: string;
  openUrl: (url: string) => void;
  /** What the link says; "I cannot get in" by itself. */
  label?: SigninText;
}

/** "I cannot get in": on every step. Its page lies over the step, which keeps what was typed and goes on waiting. */
export function Help({ hints, supportUrl, openUrl, label = 'help' }: HelpProps) {
  const t = signinTexts.use();
  const [open, setOpen] = useState(false);
  return (
    <>
      <ShopButton kind="link" onClick={() => setOpen(true)}>
        {t(label)}
      </ShopButton>
      {open && createPortal(<HelpPage hints={hints} onWrite={() => openUrl(supportUrl)} onClose={() => setOpen(false)} />, document.body)}
    </>
  );
}

function HelpPage({ hints, onWrite, onClose }: { hints: readonly Hint[]; onWrite: () => void; onClose: () => void }) {
  const t = signinTexts.use();
  const titleId = useId();
  const heading = useRef<HTMLHeadingElement>(null);
  useBackLayer(true, onClose);

  // Nothing of the step below is reached meanwhile; closed, the focus is where it was
  useEffect(() => {
    const before = document.activeElement as HTMLElement | null;
    const root = document.getElementById('root');
    const overflow = document.body.style.overflow;
    heading.current?.focus();
    if (root) root.inert = true;
    document.body.style.overflow = 'hidden';
    return () => {
      if (root) root.inert = false;
      document.body.style.overflow = overflow;
      before?.focus();
    };
  }, []);

  return (
    <div
      role="dialog"
      aria-modal="true"
      aria-labelledby={titleId}
      onKeyDown={(event) => {
        if (event.key === 'Escape') onClose();
      }}
      className={cx('fixed inset-0 z-[110] mx-auto flex w-full max-w-md flex-col bg-page', INSET)}
    >
      <div className="flex items-center gap-3 px-3 pt-3">
        <RoundButton icon={ArrowLeft} label={t('back')} onClick={onClose} />
        <h2 id={titleId} ref={heading} tabIndex={-1} className="min-w-0 flex-1 text-heading font-extrabold text-fg outline-none">
          {t('helpTitle')}
        </h2>
      </div>
      <ul className="flex min-h-0 flex-1 flex-col gap-5.5 overflow-y-auto px-5 pt-5.5 pb-4">
        {hints.map((hint) => {
          const Icon = HINT_ICONS[hint];
          return (
            <li key={hint} className="flex gap-3.5">
              <span className="flex size-10 shrink-0 items-center justify-center rounded-full bg-soft text-fg">
                <Icon aria-hidden="true" className="size-5" />
              </span>
              <span className="min-w-0 text-body leading-[22px] text-fg">{t(hint)}</span>
            </li>
          );
        })}
      </ul>
      <div className="px-5 pt-3 pb-[max(22px,calc(var(--rz-inset-bottom)+4px))]">
        <ShopButton kind="main" fullWidth onClick={onWrite}>
          {t('helpWrite')}
        </ShopButton>
      </div>
    </div>
  );
}

/** Words with something else than words in them: `nodes` stand where the text says {{name}}. */
export function RichText({ text, nodes }: { text: string; nodes: Record<string, ReactNode> }) {
  return text.split(/\{\{(\w+)\}\}/).map((part, index) => <Fragment key={index}>{index % 2 ? nodes[part] : part}</Fragment>);
}
