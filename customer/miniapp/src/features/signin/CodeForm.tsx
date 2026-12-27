import { useEffect, useRef, useState, type FormEvent } from 'react';
import { Button, Field, fieldClass } from '../../components/ui';
import { signinTexts } from '../../i18n/extra/signin';
import { useSecondsUntil } from './useSecondsUntil';

interface CodeFormProps {
  busy: boolean;
  /** What is wrong with the code, or with the last request. */
  error: string | null;
  /** When another code may be asked for (epoch ms). */
  resendAt: number;
  resent: boolean;
  onCode: (code: string) => void;
  onResend: () => void;
  onEdit: () => void;
  listen?: (onCode: (code: string) => void) => () => void;
}

/** The six digits of an SMS: typed, offered by the keyboard (one-time-code), or handed over by the platform. */
export function CodeForm({ busy, error, resendAt, resent, onCode, onResend, onEdit, listen }: CodeFormProps) {
  const t = signinTexts.use();
  const [code, setCode] = useState('');
  const seconds = useSecondsUntil(resendAt);
  const field = useRef<HTMLInputElement>(null);

  const change = (typed: string) => {
    const digits = typed.replace(/\D/g, '').slice(0, 6);
    setCode(digits);
    onEdit();
    // Whole: sent at once, so a code the keyboard filled in needs no other tap
    if (digits.length === 6 && digits !== code) onCode(digits);
  };

  const latest = useRef(change);
  useEffect(() => {
    latest.current = change;
  });
  useEffect(() => listen?.((read) => latest.current(read)), [listen]);

  // Refused: the field is ready to be corrected
  useEffect(() => {
    if (error && !busy) field.current?.focus();
  }, [error, busy]);

  const submit = (event: FormEvent) => {
    event.preventDefault();
    if (code.length === 6 && !busy) onCode(code);
  };

  return (
    <form onSubmit={submit} className="flex flex-col gap-3">
      <Field label={t('codeLabel')} error={error}>
        {(control) => (
          <input
            {...control}
            ref={field}
            type="text"
            inputMode="numeric"
            autoComplete="one-time-code"
            enterKeyHint="done"
            maxLength={12}
            value={code}
            // Not `disabled` while it is checked: that would close the keyboard and lose the focus
            readOnly={busy}
            onChange={(event) => change(event.target.value)}
            className={`${fieldClass} min-h-13 text-center text-title font-bold tracking-[0.35em]`}
            autoFocus
          />
        )}
      </Field>
      <Button type="submit" size="lg" fullWidth className="py-2" loading={busy} disabled={code.length !== 6}>
        {t('codeConfirm')}
      </Button>
      <p role="status" className="sr-only">
        {busy ? t('codeChecking') : resent ? t('resent') : ''}
      </p>
      {seconds > 0 ? (
        <p className="flex min-h-11 items-center justify-center text-center text-footnote text-fg-muted">
          {resent ? `${t('resent')} ` : ''}
          {t('resendIn', { seconds })}
        </p>
      ) : (
        <div className="flex flex-col items-center">
          <p className="text-footnote text-fg-muted">{t('codeMissing')}</p>
          <Button variant="ghost" onClick={onResend} disabled={busy}>
            {t('resend')}
          </Button>
        </div>
      )}
    </form>
  );
}
