'use client';

import { useRef, useState } from 'react';
import { BlobImage, Card, Field, fieldClass, InlineError, Pill, Section, Skeleton } from '@rizqim/ui';
import { ApiError } from '@/lib/api/client';
import { idempotencyKey } from '@/lib/api/orders';
import { useFiscalPhoto, useMarkFiscal, type FiscalCard, type FiscalFailureKind, type FiscalManualMark, type FiscalMarkInput, type FiscalRevision, type FiscalRow } from '@/lib/api/pos';
import { errorText, fieldError } from '@/lib/errors';
import { when } from '@/lib/format';
import { isMessageKey, type MessageKey, type Translate } from '@/i18n';
import { useT } from '../I18nProvider';
import { parseAmountInput } from '../orders/ordersModel';
import { money } from './posModel';
import { Facts, ReasonDialog } from './PosParts';

// The ways out of a refused fiscal receipt (config fiscal.refused_ways_out): how the last attempt ended, what was sent before, and
// "Chek boshqa kassada chiqarilgan". A receipt of a server without them has no `failure_kind`, and nothing here is shown.

export const hasWaysOut = (row: Pick<FiscalRow, 'failure_kind'>): boolean => row.failure_kind !== undefined;
export const isManual = (row: Pick<FiscalRow, 'provider'>): boolean => row.provider === 'manual';
export const isOpen = (row: Pick<FiscalRow, 'status'>): boolean => row.status === 'pending' || row.status === 'failed';

// Nothing to try again: the receipt is registered, taken back or not one of these
const FINAL = ['already_issued', 'receipt_withdrawn', 'platform_receipt'];
export const isFinal = (error: unknown): boolean => error instanceof ApiError && FINAL.includes(error.code);

// The answer never came (or the server broke in the middle of it): what was done is not known
const isLost = (error: ApiError): boolean => error.unreachable || (error.status >= 500 && error.status !== 501);

// These name the line, the field or the receipt that is wrong
const WITH_DETAIL = ['mxik_missing', 'invalid_document', 'original_receipt_invalid'];

// Every refusal in one sentence; those with a detail keep the server's own words beside ours
export function fiscalRefusal(error: unknown, t: Translate): string {
  if (!(error instanceof ApiError)) return errorText(error, t);
  if (isLost(error)) return t('pos_fis_lost');
  const key = `pos_fis_no_${error.code}`;
  if (!isMessageKey(key)) return errorText(error, t);
  const { expected, receipt_uuid: receipt } = error.data;
  const text = t(key, { expected: typeof expected === 'string' ? money(expected) : '', receipt: typeof receipt === 'string' ? receipt.slice(0, 8).toUpperCase() : '—' });
  return error.message && WITH_DETAIL.includes(error.code) ? `${text} ${error.message}` : text;
}

const KIND: Record<FiscalFailureKind, MessageKey> = { refused: 'pos_fis_kind_refused', unanswered: 'pos_fis_kind_unanswered', internal: 'pos_fis_kind_internal' };
const WHY: Record<FiscalFailureKind, MessageKey> = { refused: 'pos_fis_why_refused', unanswered: 'pos_fis_why_unanswered', internal: 'pos_fis_why_internal' };

export function FiscalPills({ row }: { row: FiscalRow }) {
  const t = useT();
  if (!hasWaysOut(row)) return null;
  return (
    <>
      {row.failure_kind && isOpen(row) && <Pill tone={row.failure_kind === 'unanswered' ? 'warning' : 'danger'}>{t(KIND[row.failure_kind])}</Pill>}
      {isManual(row) && <Pill tone="info">{t('pos_fis_manual')}</Pill>}
    </>
  );
}

export function FiscalState({ receipt }: { receipt: FiscalCard }) {
  const t = useT();
  if (!hasWaysOut(receipt)) return null;
  const said = receipt.status === 'withdrawn' ? 'pos_fis_withdrawnText' : isManual(receipt) ? 'pos_fis_manualText' : isOpen(receipt) && receipt.failure_kind ? WHY[receipt.failure_kind] : null;
  return (
    <>
      {said && (
        <Card>
          <p className="text-body text-fg">{t(said)}</p>
        </Card>
      )}
      {isOpen(receipt) && receipt.may_be_registered && (
        <p role="note" className="rounded-control bg-warning-soft px-3 py-2.5 text-body text-warning-soft-fg">
          {t('pos_fis_mayBe')}
        </p>
      )}
    </>
  );
}

// The receipt of another till that was written down for this one: what the paper says, who wrote it, and its photo
// (only who may mark a receipt may open it)
export function ManualMark({ uuid, mark, canSeePhoto }: { uuid: string; mark: FiscalManualMark; canSeePhoto: boolean }) {
  const t = useT();
  const by = mark.by_rizqim ? t('pos_fis_markedByRizqim') : mark.marked_by?.name;
  return (
    <Section title={t('pos_fis_markedTitle')}>
      <Card className="flex flex-col gap-3">
        <Facts
          rows={[
            [t('pos_fis_terminal'), mark.terminal],
            [t('pos_fis_number'), mark.number],
            [t('pos_fis_markTime'), when(mark.issued_at)],
            ...(mark.sign ? ([[t('pos_fis_sign'), mark.sign]] as const) : []),
            [t('pos_fis_markedReason'), mark.reason],
            ...(by ? ([[t('pos_fis_markedBy'), by]] as const) : []),
            ...(mark.approved_by ? ([[t('pos_fis_markedApprovedBy'), mark.approved_by.name]] as const) : []),
            [t('pos_fis_markedAt'), when(mark.created_at)],
            ...(mark.has_photo && !canSeePhoto ? ([[t('pos_fis_markPhoto'), t('pos_fis_photoHidden')]] as const) : []),
          ]}
        />
        {mark.may_be_registered && (
          <p role="note" className="rounded-control bg-warning-soft px-3 py-2.5 text-footnote text-warning-soft-fg">
            {t('pos_fis_markedMayBe')}
          </p>
        )}
        {mark.has_photo && canSeePhoto && <MarkPhoto uuid={uuid} />}
      </Card>
    </Section>
  );
}

function MarkPhoto({ uuid }: { uuid: string }) {
  const t = useT();
  const photo = useFiscalPhoto(uuid);
  if (photo.data) return <BlobImage blob={photo.data.blob} alt={t('pos_fis_markPhoto')} openLabel={t('pos_fis_photoOpen')} failedText={t('pos_fis_photoFailed')} />;
  if (photo.isError) return <InlineError title={t('pos_fis_photoFailed')} message={errorText(photo.error, t)} retryLabel={t('retry')} retrying={photo.isFetching} onRetry={() => void photo.refetch()} />;
  return (
    <div role="status" aria-busy="true" aria-label={t('pos_fis_photoLoading')}>
      <Skeleton className="h-40 w-full" />
    </div>
  );
}

export function FiscalHistory({ revisions }: { revisions: FiscalRevision[] }) {
  const t = useT();
  if (revisions.length === 0) return null;
  return (
    <Section title={t('pos_fis_history')}>
      <ol aria-label={t('pos_fis_history')} className="flex flex-col gap-2">
        {revisions.map((kept) => (
          <li key={kept.revision}>
            <Card className="flex flex-col gap-1.5">
              <span className="flex flex-wrap items-center gap-2">
                <span className="text-body font-bold text-fg">{t('pos_fis_histItem', { n: kept.revision + 1 })}</span>
                {kept.failure_kind && <Pill tone={kept.failure_kind === 'unanswered' ? 'warning' : 'danger'}>{t(KIND[kept.failure_kind])}</Pill>}
              </span>
              <span className="text-footnote text-fg-muted">
                {kept.replaced_by ? t('pos_fis_histReplacedBy', { at: when(kept.replaced_at), name: kept.replaced_by.name }) : t('pos_fis_histReplaced', { at: when(kept.replaced_at) })}
              </span>
              {kept.error && <span className="break-words text-footnote text-fg">{kept.error}</span>}
              <ul className="flex flex-col gap-1 text-footnote">
                {kept.lines.map((line, index) => (
                  <li key={index} className="flex items-start justify-between gap-3">
                    <span className="min-w-0 break-words text-fg">
                      {line.name ?? '—'}
                      {line.mxik_code && <span className="text-fg-muted"> · MXIK {line.mxik_code}</span>}
                    </span>
                    <span className="shrink-0 font-bold">{line.amount ? money(line.amount) : '—'}</span>
                  </li>
                ))}
              </ul>
              <span className="text-footnote text-fg-muted">
                {t('pos_fis_histVat', { vat: money(kept.vat_total) })} · {t('pos_fis_attempts', { count: kept.attempts })}
              </span>
            </Card>
          </li>
        ))}
      </ol>
    </Section>
  );
}

export function Agree({ label, checked, busy, onChange }: { label: string; checked: boolean; busy: boolean; onChange: (checked: boolean) => void }) {
  return (
    <label className="flex min-h-11 cursor-pointer items-center gap-3 text-body text-fg">
      <input type="checkbox" className="size-5 shrink-0 accent-[var(--color-brand)]" checked={checked} disabled={busy} onChange={(event) => onChange(event.target.checked)} />
      <span>{label}</span>
    </label>
  );
}

const regimeName = (regime: unknown, t: Translate): string => {
  const key = `pos_fis_regime_${String(regime)}`;
  return isMessageKey(key) ? t(key) : typeof regime === 'string' ? regime : '—';
};

// 409 `tax_regime_changed`: the receipt goes under the new regime only on the member's yes
export function RegimeQuestion({ error, agreed, busy, onChange }: { error: ApiError; agreed: boolean; busy: boolean; onChange: (agreed: boolean) => void }) {
  const t = useT();
  return (
    <div role="note" className="rounded-control bg-warning-soft px-3 py-2.5 text-warning-soft-fg">
      <p className="text-footnote font-bold">{t('pos_fis_regime', { stored: regimeName(error.data.stored, t), current: regimeName(error.data.current, t) })}</p>
      <Agree label={t('pos_fis_regimeAgree')} checked={agreed} busy={busy} onChange={onChange} />
    </div>
  );
}

// One Idempotency-Key per content of a mark. It is kept until the mark is done, so pressing again after an answer that never came,
// also in a dialog opened anew, repeats the same request; the backend frees a key it refused, so a refused one may be used again.
export function useMarkKeys() {
  const keys = useRef(new Map<string, string>());
  return {
    keyOf: ({ photo, ...fields }: FiscalMarkInput): string => {
      const content = JSON.stringify([fields, photo ? [photo.name, photo.size, photo.lastModified] : null]);
      const key = keys.current.get(content) ?? idempotencyKey();
      keys.current.set(content, key);
      return key;
    },
    done: () => keys.current.clear(),
  };
}

const PHOTO_TYPES = ['image/jpeg', 'image/png', 'image/webp'];
const MAX_PHOTO_BYTES = 10 * 1024 * 1024;

export function MarkDialog({ receipt, keys, onDone, onRefused, onClose }: { receipt: FiscalCard; keys: ReturnType<typeof useMarkKeys>; onDone: () => void; onRefused: (error: unknown) => void; onClose: () => void }) {
  const t = useT();
  const mark = useMarkFiscal();
  const [terminal, setTerminal] = useState('');
  const [number, setNumber] = useState('');
  const [time, setTime] = useState('');
  const [amountText, setAmountText] = useState('');
  const [sign, setSign] = useState('');
  const [photo, setPhoto] = useState<File | null>(null);
  const [confirmed, setConfirmed] = useState(false);
  // 409 `may_be_registered`: a second yes
  const [doubt, setDoubt] = useState(false);
  const [doubtAccepted, setDoubtAccepted] = useState(false);

  const at = time === '' ? null : new Date(time);
  const issuedAt = at && !Number.isNaN(at.getTime()) ? at.toISOString() : null;
  const amount = parseAmountInput(amountText);
  const otherSum = amountText.trim() !== '' && (amount === null || Number(amount) !== Number(receipt.total));
  const badPhoto = photo !== null && (!PHOTO_TYPES.includes(photo.type) || photo.size > MAX_PHOTO_BYTES);
  const ready = terminal.trim() !== '' && number.trim() !== '' && issuedAt !== null && amount !== null && !otherSum && !badPhoto && confirmed && (!doubt || doubtAccepted);
  const busy = mark.isPending;
  const askedAgain = mark.error instanceof ApiError && mark.error.code === 'may_be_registered';

  const submit = (reason: string) => {
    if (issuedAt === null || amount === null) return;
    const input: FiscalMarkInput = { terminal: terminal.trim(), number: number.trim(), issuedAt, amount, sign: sign.trim(), reason, photo, confirmMayBeRegistered: doubt };
    mark.mutate(
      { uuid: receipt.uuid, input, key: keys.keyOf(input) },
      {
        onSuccess: () => {
          keys.done();
          onDone();
        },
        onError: (error) => {
          if (error instanceof ApiError && error.code === 'may_be_registered') setDoubt(true);
          else onRefused(error);
        },
      },
    );
  };

  return (
    <ReasonDialog
      title={t('pos_fis_mark')}
      text={t('pos_fis_markText', { total: money(receipt.total) })}
      submitLabel={doubt ? t('pos_fis_markAnyway') : t('pos_fis_markSubmit')}
      tone={doubt ? 'danger' : 'primary'}
      busy={busy}
      canSubmit={ready}
      error={mark.error && !askedAgain ? fiscalRefusal(mark.error, t) : null}
      reasonError={fieldError(mark.error, 'reason')}
      onClose={onClose}
      onSubmit={submit}
    >
      <Field label={t('pos_fis_terminal')} error={fieldError(mark.error, 'terminal')}>
        {(control) => <input {...control} required maxLength={64} autoComplete="off" className={fieldClass} value={terminal} onChange={(event) => setTerminal(event.target.value)} />}
      </Field>
      <Field label={t('pos_fis_number')} error={fieldError(mark.error, 'number')}>
        {(control) => <input {...control} required maxLength={64} autoComplete="off" className={fieldClass} value={number} onChange={(event) => setNumber(event.target.value)} />}
      </Field>
      <Field label={t('pos_fis_markTime')} error={fieldError(mark.error, 'issued_at')}>
        {(control) => <input {...control} required type="datetime-local" className={fieldClass} value={time} onChange={(event) => setTime(event.target.value)} />}
      </Field>
      <Field label={t('pos_fis_markAmount')} error={otherSum ? t('pos_fis_no_amount_mismatch', { expected: money(receipt.total) }) : fieldError(mark.error, 'amount')}>
        {(control) => <input {...control} required inputMode="decimal" autoComplete="off" className={fieldClass} value={amountText} onChange={(event) => setAmountText(event.target.value)} />}
      </Field>
      <Field label={t('pos_fis_markSign')} error={fieldError(mark.error, 'sign')}>
        {(control) => <input {...control} maxLength={64} autoComplete="off" className={fieldClass} value={sign} onChange={(event) => setSign(event.target.value)} />}
      </Field>
      <Field label={t('pos_fis_markPhoto')} hint={t('pos_fis_markPhotoHint')} error={badPhoto ? t('pos_fis_markPhotoBad') : fieldError(mark.error, 'photo')}>
        {(control) => <input {...control} type="file" accept={PHOTO_TYPES.join(',')} className={fieldClass} onChange={(event) => setPhoto(event.target.files?.[0] ?? null)} />}
      </Field>
      <Agree label={t('pos_fis_markConfirm')} checked={confirmed} busy={busy} onChange={setConfirmed} />
      {doubt && (
        <div role="alert" className="rounded-control bg-danger-soft px-3 py-2.5 text-danger-soft-fg">
          <p className="text-footnote font-bold">{t('pos_fis_markDoubt')}</p>
          <Agree label={t('pos_fis_markDoubtAgree')} checked={doubtAccepted} busy={busy} onChange={setDoubtAccepted} />
        </div>
      )}
    </ReasonDialog>
  );
}
