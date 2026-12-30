'use client';

import { useState, type FormEvent } from 'react';
import { getApiFieldError, type FiscalReceipt, type ManualMarkInput } from '@rizqim/staff';
import { Button, Field, FormError, fieldClass, formatMoney } from '@rizqim/ui';
import { useI18n } from '../I18nProvider';
import { Check } from '../management/fields';
import { fromLocalInput, parseAmountInput } from '../staffpay/describe';
import { StepHeading } from './WhatHappened';

const PHOTO_TYPES = ['image/jpeg', 'image/png', 'image/webp'];
const MAX_PHOTO_BYTES = 10 * 1024 * 1024;
// Two devices, two clocks (FiscalService::CLOCK_LEEWAY_MINUTES decides; this only spares a request)
const CLOCK_LEEWAY_MS = 5 * 60_000;

// "Chek boshqa kassada chiqarilgan": what the paper receipt says. The sum and the time are checked here as the server does; after
// 409 `may_be_registered` (`doubt`) it takes a second yes.
export function ManualMarkForm({
  receipt,
  busy,
  doubt,
  error,
  failure,
  onSubmit,
  onBack,
}: {
  receipt: Pick<FiscalReceipt, 'type' | 'total'>;
  busy: boolean;
  doubt: boolean;
  error: unknown;
  failure: string | null;
  onSubmit: (input: ManualMarkInput) => void;
  onBack: () => void;
}) {
  const { t, language } = useI18n();
  const [terminal, setTerminal] = useState('');
  const [number, setNumber] = useState('');
  const [time, setTime] = useState('');
  const [amountText, setAmountText] = useState('');
  const [sign, setSign] = useState('');
  const [reason, setReason] = useState('');
  const [photo, setPhoto] = useState<File | null>(null);
  const [confirmed, setConfirmed] = useState(false);
  const [doubtAccepted, setDoubtAccepted] = useState(false);
  const [late, setLate] = useState(false);

  const issuedAt = fromLocalInput(time);
  const amount = parseAmountInput(amountText);
  const otherSum = amountText.trim() !== '' && (amount === null || Number(amount) !== Number(receipt.total));
  const badPhoto = photo !== null && (!PHOTO_TYPES.includes(photo.type) || photo.size > MAX_PHOTO_BYTES);
  const ready = terminal.trim() !== '' && number.trim() !== '' && issuedAt !== null && !late && amount !== null && !otherSum && !badPhoto && reason.trim().length >= 3 && confirmed && (!doubt || doubtAccepted);
  const total = formatMoney(receipt.total, language);

  const submit = (event: FormEvent) => {
    event.preventDefault();
    if (!ready || busy || issuedAt === null || amount === null) return;
    onSubmit({ terminal: terminal.trim(), number: number.trim(), issuedAt, amount, sign: sign.trim(), reason: reason.trim(), photo, confirmMayBeRegistered: doubt });
  };

  return (
    <form onSubmit={submit} noValidate className="flex flex-col gap-4">
      <StepHeading>{t('fiscal_rc_mm_open')}</StepHeading>
      <p className="text-footnote text-fg-muted">{t('fiscal_rc_mm_intro', { total })}</p>
      <Field label={t('fiscal_rc_mm_terminal')} error={getApiFieldError(error, 'terminal')}>
        {(control) => <input {...control} required maxLength={64} autoComplete="off" disabled={busy} className={fieldClass} value={terminal} onChange={(event) => setTerminal(event.target.value)} />}
      </Field>
      <Field label={t('fiscal_rc_mm_number')} error={getApiFieldError(error, 'number')}>
        {(control) => <input {...control} required maxLength={64} autoComplete="off" disabled={busy} className={fieldClass} value={number} onChange={(event) => setNumber(event.target.value)} />}
      </Field>
      <Field label={t('fiscal_rc_mm_issuedAt')} error={late ? t('fiscal_rc_no_issued_at_invalid') : getApiFieldError(error, 'issued_at')}>
        {(control) => (
          <input
            {...control}
            required
            type="datetime-local"
            disabled={busy}
            className={fieldClass}
            value={time}
            onChange={(event) => {
              const at = fromLocalInput(event.target.value);
              setTime(event.target.value);
              setLate(at !== null && Date.parse(at) > Date.now() + CLOCK_LEEWAY_MS);
            }}
          />
        )}
      </Field>
      <Field label={t('fiscal_rc_mm_amount')} error={otherSum ? t('fiscal_rc_no_amount_mismatch', { expected: total }) : getApiFieldError(error, 'amount')}>
        {(control) => <input {...control} required inputMode="decimal" autoComplete="off" disabled={busy} className={fieldClass} value={amountText} onChange={(event) => setAmountText(event.target.value)} />}
      </Field>
      <Field label={t('fiscal_rc_mm_sign')} error={getApiFieldError(error, 'sign')}>
        {(control) => <input {...control} maxLength={64} autoComplete="off" disabled={busy} className={fieldClass} value={sign} onChange={(event) => setSign(event.target.value)} />}
      </Field>
      <Field label={t('fiscal_rc_mm_photo')} hint={t('fiscal_rc_mm_photoHint')} error={badPhoto ? t('fiscal_rc_mm_photoBad') : getApiFieldError(error, 'photo')}>
        {(control) => <input {...control} type="file" accept={PHOTO_TYPES.join(',')} disabled={busy} className={fieldClass} onChange={(event) => setPhoto(event.target.files?.[0] ?? null)} />}
      </Field>
      <Field label={t('fiscal_rc_mm_reason')} hint={t('fiscal_rc_mm_reasonHint')} error={getApiFieldError(error, 'reason')}>
        {(control) => <textarea {...control} required minLength={3} maxLength={500} rows={2} disabled={busy} className={fieldClass} value={reason} onChange={(event) => setReason(event.target.value)} />}
      </Field>
      <Check label={t(receipt.type === 'sale' ? 'fiscal_rc_mm_confirm' : 'fiscal_rc_mm_confirmOther')} checked={confirmed} onChange={setConfirmed} disabled={busy} />
      {doubt && (
        <div role="alert" className="flex flex-col gap-1 rounded-control bg-danger-soft px-3 py-2.5 text-danger-soft-fg">
          <p className="text-footnote font-bold">{t('fiscal_rc_mm_doubt')}</p>
          <Check label={t('fiscal_rc_mm_doubtAgree')} checked={doubtAccepted} onChange={setDoubtAccepted} disabled={busy} />
        </div>
      )}
      <FormError message={failure} />
      <div className="flex gap-2 [&>*]:flex-1">
        <Button variant="secondary" onClick={onBack} disabled={busy}>
          {t('fiscal_rc_back')}
        </Button>
        <Button type="submit" variant={doubt ? 'danger' : 'primary'} loading={busy} disabled={!ready}>
          {doubt ? t('fiscal_rc_mm_submitAnyway') : t('fiscal_rc_mm_submit')}
        </Button>
      </div>
    </form>
  );
}
