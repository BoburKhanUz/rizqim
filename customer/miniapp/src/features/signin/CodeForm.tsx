import { useEffect, useId, useRef, useState, type ClipboardEvent, type FormEvent, type ReactNode } from 'react';
import { ActionBar, ShopButton } from '../../components/look';
import { cx } from '../../components/ui';
import { signinTexts } from '../../i18n/extra/signin';
import { CodeBoxes } from './CodeBoxes';
import { keepFocus } from './keepFocus';
import { useTyping } from './useTyping';
import { useSecondsUntil } from './useSecondsUntil';
import { CODE_LENGTH, codeInside, codeTyped } from './words';

interface CodeFormProps {
  busy: boolean;
  /** What is wrong with the code, or with the last request. */
  error: string | null;
  /** The error is the server's no to the code itself. */
  refused?: boolean;
  /** `handedOver`: sent by itself, as `listen` gave it. */
  onCode: (code: string, handedOver: boolean) => void;
  onEdit: () => void;
  /** 'telegram': the bot sent it. The phone's "code from an SMS" is offered for an SMS only. */
  from?: 'sms' | 'telegram';
  /** When another code may be asked for (epoch ms). Left out: this form does not ask for one. */
  resendAt?: number;
  resent?: boolean;
  onResend?: () => void;
  /** A code the platform hands over: of the SMS, or the one copied from the bot's message. Not listened to while a code is checked. */
  listen?: (onCode: (code: string, fillOnly?: boolean) => void) => () => void;
  /** A screen of its own: the button stands at the bottom, above the keyboard. Else it is right under the field (a dialog). */
  docked?: boolean;
  /** Under the field: the other ways on. */
  children?: ReactNode;
}

/** The six digits of a code: typed, pasted, offered by the keyboard (one-time-code), or handed over by the platform. */
export function CodeForm({ busy, error, refused = false, onCode, onEdit, from = 'sms', resendAt, resent = false, onResend, listen, docked = false, children }: CodeFormProps) {
  const t = signinTexts.use();
  const [code, setCode] = useState('');
  const [short, setShort] = useState(false);
  const [handed, setHanded] = useState(false);
  const field = useRef<HTMLInputElement>(null);
  const id = useId();
  const { tight } = useTyping();
  const problem = error ?? (short ? t('codeShort') : null);

  // Nobody typed it, so there is nothing to correct in it
  if (handed && refused && !busy) {
    setHanded(false);
    setCode('');
  }

  const take = (digits: string, from: 'person' | 'platform' | 'platformToFill' = 'person') => {
    setCode(digits);
    setHanded(from !== 'person');
    setShort(false);
    onEdit();
    // Whole: sent at once, so a code that was pasted or filled in needs no other tap
    if (digits.length === CODE_LENGTH && (from === 'platform' || (from === 'person' && digits !== code))) onCode(digits, from === 'platform');
  };

  const latest = useRef(take);
  useEffect(() => {
    latest.current = take;
  });
  useEffect(() => {
    if (!busy) return listen?.((read, fillOnly) => latest.current(codeTyped(read), fillOnly ? 'platformToFill' : 'platform'));
  }, [listen, busy]);

  // Refused: the field is ready to be corrected
  useEffect(() => {
    if (error && !busy) field.current?.focus();
  }, [error, busy]);

  const submit = (event: FormEvent) => {
    event.preventDefault();
    if (busy) return;
    if (code.length === CODE_LENGTH) return onCode(code, false);
    setShort(true);
    field.current?.focus();
  };

  // The bot's whole message may be what was copied
  const paste = (event: ClipboardEvent) => {
    const found = codeInside(event.clipboardData.getData('text'));
    if (!found || busy) return;
    event.preventDefault();
    take(found);
  };

  const button = (
    <ShopButton type="submit" kind="main" fullWidth loading={busy} disabled={!docked && code.length !== CODE_LENGTH} onMouseDown={keepFocus}>
      {t('codeConfirm')}
    </ShopButton>
  );
  const again = resendAt !== undefined && onResend && <SendAgain at={resendAt} resent={resent} busy={busy} onResend={onResend} centered={!docked} />;

  return (
    <form onSubmit={submit} className="flex flex-col">
      <label htmlFor={id} className="sr-only">
        {t(from === 'telegram' ? 'botCodeLabel' : 'codeLabel')}
      </label>
      <CodeBoxes
        id={id}
        ref={field}
        type="text"
        autoComplete={from === 'sms' ? 'one-time-code' : 'off'}
        value={code}
        // Not `disabled` while it is checked: that would close the keyboard and lose the focus
        readOnly={busy}
        onChange={(event) => take(codeTyped(event.target.value, code))}
        onPaste={paste}
        aria-invalid={problem ? true : undefined}
        aria-describedby={problem ? `${id}-note` : undefined}
        autoFocus
      />
      {problem && (
        <p id={`${id}-note`} role="alert" className="mt-2.5 text-note font-bold text-danger-soft-fg">
          {problem}
        </p>
      )}
      <p role="status" className="sr-only">
        {busy ? t('codeChecking') : resent ? t('resent') : ''}
      </p>
      {docked ? (
        <>
          {again}
          {children}
          <ActionBar>{button}</ActionBar>
        </>
      ) : (
        <>
          <div className={tight ? 'mt-2.5' : 'mt-4'}>{button}</div>
          {/* A low phone with the keyboard open: one row, so that no way on is under it */}
          <div className={tight && children ? 'mt-1 flex items-center justify-between gap-4 [&>*]:mt-0' : 'contents'}>
            {again}
            {children}
          </div>
        </>
      )}
    </form>
  );
}

function SendAgain({ at, resent, busy, onResend, centered }: { at: number; resent: boolean; busy: boolean; onResend: () => void; centered: boolean }) {
  const t = signinTexts.use();
  const seconds = useSecondsUntil(at);
  const { tight } = useTyping();
  return (
    <div className={cx('flex items-center', tight ? 'mt-1' : 'mt-1.5', (seconds === 0 || !tight) && 'min-h-11', centered && !tight && 'justify-center text-center')}>
      {seconds > 0 ? (
        <p className="text-body text-fg-muted">
          {resent ? `${t('resent')} ` : ''}
          {t('resendIn', { seconds })}
        </p>
      ) : (
        <ShopButton kind="link" onClick={onResend} onMouseDown={keepFocus} disabled={busy}>
          {t('resend')}
        </ShopButton>
      )}
    </div>
  );
}
