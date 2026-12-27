// What the sign-in screens and the screens before the app are made of. They fit 360x640 with 130% text and scroll when they
// do not; the main button stands right under the field, so an open keyboard does not cover it.
import { useEffect, useRef, useState, type ReactNode } from 'react';
import { ArrowLeft, LifeBuoy } from 'lucide-react';
import { Button, Dialog, IconButton } from '../../components/ui';
import { signinTexts, type SigninText } from '../../i18n/extra/signin';
import { useLanguageStore, type Language } from '../../store/languageStore';

interface ScreenProps {
  title: string;
  text?: ReactNode;
  /** The top line: the way back, or the languages. */
  top?: ReactNode;
  /** Above the title: the logo. */
  brand?: ReactNode;
  children?: ReactNode;
  footer?: ReactNode;
  /** A new step: a screen reader starts from its title. Not on the first screen, nor where a field takes the focus. */
  focusTitle?: boolean;
}

export function Screen({ title, text, top, brand, children, footer, focusTitle = false }: ScreenProps) {
  const heading = useRef<HTMLHeadingElement>(null);
  useEffect(() => {
    if (focusTitle) heading.current?.focus();
  }, [focusTitle, title]);

  return (
    <main className="mx-auto flex min-h-dvh w-full max-w-md flex-col gap-5 p-inset-screen">
      {top && <div className="-mt-3 flex min-h-11 items-center">{top}</div>}
      <div className="flex flex-col gap-2">
        {brand}
        <h1 ref={heading} tabIndex={-1} className="text-title font-bold text-fg outline-none">
          {title}
        </h1>
        {text && <div className="text-body text-fg-muted">{text}</div>}
      </div>
      {children}
      {footer && <div className="mt-auto flex flex-col gap-3 pt-2">{footer}</div>}
    </main>
  );
}

export function BackLine({ onBack, disabled }: { onBack: () => void; disabled?: boolean }) {
  const t = signinTexts.use();
  return <IconButton icon={ArrowLeft} label={t('back')} onClick={onBack} disabled={disabled} className="-ml-3" />;
}

const LANGUAGES: readonly { code: Language; name: string }[] = [
  { code: 'uz', name: "O'zbekcha" },
  { code: 'ru', name: 'Русский' },
  { code: 'en', name: 'English' },
];

/** Each language by its own name: readable whatever language is on. */
export function LanguageSwitch() {
  const t = signinTexts.use();
  const { language, setLanguage } = useLanguageStore();
  return (
    <div role="group" aria-label={t('language')} className="-mx-2 flex flex-wrap">
      {LANGUAGES.map(({ code, name }) => (
        <button
          key={code}
          type="button"
          lang={code}
          aria-pressed={language === code}
          onClick={() => setLanguage(code)}
          className={`min-h-11 rounded-control px-2 text-footnote font-bold focus-visible:outline-2 focus-visible:outline-brand ${
            language === code ? 'text-brand underline decoration-2 underline-offset-8' : 'text-fg-muted'
          }`}
        >
          {name}
        </button>
      ))}
    </div>
  );
}

/** "I cannot get in": on every step, always the same place (the bottom). */
export function Help({ hints, supportUrl, openUrl }: { hints: readonly SigninText[]; supportUrl: string; openUrl: (url: string) => void }) {
  const t = signinTexts.use();
  const [open, setOpen] = useState(false);
  return (
    <>
      <Button variant="ghost" icon={LifeBuoy} fullWidth onClick={() => setOpen(true)}>
        {t('help')}
      </Button>
      <Dialog
        open={open}
        onClose={() => setOpen(false)}
        title={t('helpTitle')}
        footer={<Button onClick={() => openUrl(supportUrl)}>{t('helpWrite')}</Button>}
      >
        <ul className="flex list-disc flex-col gap-2 pl-5 text-body text-fg">
          {hints.map((hint) => (
            <li key={hint}>{t(hint)}</li>
          ))}
        </ul>
      </Dialog>
    </>
  );
}
