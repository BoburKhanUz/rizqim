// What stands before the app for a signed-in person, and the two windows over it. The layout is the sign-in's
// (features/signin/parts.tsx).
import { useRef, useState, type FormEvent } from 'react';
import { formatDate, formatDateTime } from '@rizqim/ui';
import type { Failure } from '../../../features/signin/answers';
import { CodeForm } from '../../../features/signin/CodeForm';
import { Help, Screen } from '../../../features/signin/parts';
import { Button, Dialog, Field, fieldClass, FormError, Spinner } from '../../../features/signin/ui';
import { failureText, maskedPhone } from '../../../features/signin/words';
import { RESEND_AFTER_MS } from '../../../features/signin/useSignInFlow';
import { signinTexts, type SigninText } from '../../../i18n/extra/signin';
import { getUzPhoneDigits } from '../../../lib/phone';
import { useAuthStore } from '../../../store/authStore';
import { useLanguageStore } from '../../../store/languageStore';
import { native } from '../native';
import { sessionBridge } from '../session/bridge';
import { endSession, nameAnswered, startSession, type PendingDeletion } from '../session/session';
import { answerNotice, cancelDeletion, proveNumber, saveName, sendProofCode, snoozeProof, type SignInNotice } from './account';
import { supportUrl, useAppConfig } from './appConfig';
import { SNOOZE_MS } from './proof';

/** One request of a screen at a time, with what went wrong in words. */
function useAsk() {
  const t = signinTexts.use();
  const [busy, setBusy] = useState(false);
  const [failure, setFailure] = useState<Failure | null>(null);
  const running = useRef(false);
  const ask = async (work: () => Promise<Failure | null>): Promise<boolean> => {
    if (running.current) return false;
    running.current = true;
    setBusy(true);
    setFailure(null);
    const problem = await work().catch((): Failure => ({ code: 'server' }));
    running.current = false;
    setBusy(false);
    setFailure(problem);
    return problem === null;
  };
  return { busy, error: failure && failureText(t, failure), ask, clear: () => setFailure(null) };
}

const openUrl = (url: string) => native().openExternal(url);
const listenForCode = (onCode: (code: string) => void) => sessionBridge().listenForCode?.(onCode) ?? (() => {});

function SignOutButton({ disabled }: { disabled?: boolean }) {
  const t = signinTexts.use();
  return (
    <Button variant="ghost" fullWidth disabled={disabled} onClick={() => void endSession()}>
      {t('signOut')}
    </Button>
  );
}

export function Opening() {
  const t = signinTexts.use();
  return (
    <div role="status" className="flex min-h-dvh items-center justify-center p-inset-screen text-brand">
      <Spinner className="size-8" />
      <span className="sr-only">{t('loading')}</span>
    </div>
  );
}

export function UnreachableScreen() {
  const t = signinTexts.use();
  return (
    <Screen title={t('unreachableTitle')} text={t('unreachableText')} footer={<SignOutButton />} focusTitle>
      <Button size="lg" fullWidth className="py-2" onClick={() => void startSession()}>
        {t('tryAgain')}
      </Button>
    </Screen>
  );
}

export function UpdateScreen({ onOrders }: { onOrders?: () => void }) {
  const t = signinTexts.use();
  const storeUrl = useAppConfig((config) => config.storeUrl);
  return (
    <Screen title={t('outdatedTitle')} text={t('outdatedText')} footer={<Help hints={['helpAccount']} supportUrl={supportUrl()} openUrl={openUrl} />} focusTitle>
      {storeUrl && (
        <Button size="lg" fullWidth className="py-2" onClick={() => openUrl(storeUrl)}>
          {t('outdatedUpdate')}
        </Button>
      )}
      {onOrders && (
        <div className="flex flex-col gap-2">
          <Button variant="secondary" size="lg" fullWidth className="py-2" onClick={onOrders}>
            {t('outdatedOrders')}
          </Button>
          <p className="text-footnote text-fg-muted">{t('outdatedOrdersText')}</p>
        </div>
      )}
    </Screen>
  );
}

const HELD: Record<string, SigninText> = {
  refund_due: 'deletionHeldRefund',
  open_order: 'deletionHeldOrder',
  open_complaint: 'deletionHeldComplaint',
  new_date_pending: 'deletionHeldDate',
  // K2: a former courier's account with a store; only a debt may come with the day the deletion goes ahead anyway
  courier_credit: 'deletionHeldCourierCredit',
  courier_debt: 'deletionHeldCourierDebt',
};

export function DeletionScreen({ deletion }: { deletion: PendingDeletion }) {
  const t = signinTexts.use();
  const { language } = useLanguageStore();
  const { busy, error, ask } = useAsk();
  const held = deletion.heldReason ? HELD[deletion.heldReason] : undefined;
  const debtUntil = deletion.heldReason === 'courier_debt' ? deletion.executeAfter : null;
  return (
    <Screen
      title={t('deletionTitle')}
      text={
        <>
          <p>{debtUntil ? t('deletionHeldCourierDebtOn', { date: formatDate(debtUntil, language) }) : held ? t(held) : deletion.executeAfter ? t('deletionOn', { date: formatDate(deletion.executeAfter, language) }) : t('deletionNoDate')}</p>
          <p className="mt-2">{t('deletionLocked')}</p>
        </>
      }
      footer={
        <>
          <Help hints={['helpAccount']} supportUrl={supportUrl()} openUrl={openUrl} />
          <SignOutButton disabled={busy} />
        </>
      }
      focusTitle
    >
      <FormError message={error} />
      <Button size="lg" fullWidth className="py-2" loading={busy} onClick={() => void ask(cancelDeletion)}>
        {t('deletionCancel')}
      </Button>
    </Screen>
  );
}

export function NameScreen() {
  const t = signinTexts.use();
  const [name, setName] = useState('');
  const { busy, error, ask, clear } = useAsk();
  const done = nameAnswered;
  const submit = async (event: FormEvent) => {
    event.preventDefault();
    if (name.trim() && (await ask(() => saveName(name.trim())))) done();
  };
  return (
    <Screen
      title={t('nameTitle')}
      text={t('nameText')}
      footer={
        <Button variant="ghost" fullWidth disabled={busy} onClick={done}>
          {t('nameSkip')}
        </Button>
      }
    >
      <form onSubmit={(event) => void submit(event)} className="flex flex-col gap-3">
        <Field label={t('nameLabel')} error={error}>
          {(control) => (
            <input
              {...control}
              type="text"
              autoComplete="given-name"
              autoCapitalize="words"
              enterKeyHint="done"
              maxLength={60}
              value={name}
              readOnly={busy}
              onChange={(event) => {
                setName(event.target.value);
                clear();
              }}
              className={`${fieldClass} min-h-13`}
              autoFocus
            />
          )}
        </Field>
        <Button type="submit" size="lg" fullWidth className="py-2" loading={busy} disabled={name.trim() === ''}>
          {t('nameSave')}
        </Button>
      </form>
    </Screen>
  );
}

/** "Get a code", then its field: for the account's own number, which is not typed. */
function ProofSteps() {
  const t = signinTexts.use();
  const [resendAt, setResendAt] = useState<number | null>(null);
  const [resent, setResent] = useState(false);
  const { busy, error, ask, clear } = useAsk();
  const send = async () => {
    const again = resendAt !== null;
    setResent(false);
    if (!(await ask(sendProofCode))) return;
    setResendAt(Date.now() + RESEND_AFTER_MS);
    setResent(again);
  };
  if (resendAt === null) {
    return (
      <>
        <FormError message={error} />
        <Button size="lg" fullWidth className="py-2" loading={busy} onClick={() => void send()}>
          {t('sendCode')}
        </Button>
      </>
    );
  }
  return (
    <CodeForm
      busy={busy}
      error={error}
      resendAt={resendAt}
      resent={resent}
      onCode={(code) => void ask(() => proveNumber(code))}
      onResend={() => void send()}
      onEdit={clear}
      listen={listenForCode}
    />
  );
}

function useOwnNumber(): string {
  const phone = useAuthStore((state) => state.user?.phone);
  const digits = getUzPhoneDigits(phone);
  return digits ? maskedPhone(digits) : (phone ?? '');
}

export function ProofScreen() {
  const t = signinTexts.use();
  const phone = useOwnNumber();
  return (
    <Screen
      title={t('proofOfferTitle')}
      text={
        <>
          <p>{t('proofForcedText', { phone })}</p>
          <p className="mt-2">{t('proofLostNumber')}</p>
        </>
      }
      footer={
        <>
          <Help hints={['helpSms', 'helpLimit', 'helpAccount']} supportUrl={supportUrl()} openUrl={openUrl} />
          <SignOutButton />
        </>
      }
      focusTitle
    >
      <ProofSteps />
    </Screen>
  );
}

export function ProofOffer() {
  const t = signinTexts.use();
  const phone = useOwnNumber();
  const later = () => snoozeProof(Date.now() + SNOOZE_MS);
  return (
    <Dialog open onClose={later} title={t('proofOfferTitle')} description={t('proofOfferText', { phone })}>
      <div className="flex flex-col gap-3">
        <ProofSteps />
        <Button variant="ghost" fullWidth onClick={later}>
          {t('later')}
        </Button>
      </div>
    </Dialog>
  );
}

export function NoticeWindow({ notice }: { notice: SignInNotice }) {
  const t = signinTexts.use();
  const { language } = useLanguageStore();
  const { busy, error, ask } = useAsk();
  return (
    <Dialog
      open
      variant="center"
      role="alertdialog"
      hideClose
      busy={busy}
      // Only an answer closes it
      onClose={() => {}}
      title={t('noticeTitle')}
      description={t('noticeText', { device: notice.device || t('noticeUnknownDevice'), time: formatDateTime(notice.at, language) })}
    >
      <p className="text-footnote text-fg-muted">{t('noticeExplain')}</p>
      <FormError message={error} />
      <div className="flex flex-col gap-2">
        <Button fullWidth disabled={busy} onClick={() => void ask(() => answerNotice(notice, 'me'))}>
          {t('noticeMe')}
        </Button>
        <Button variant="danger" fullWidth disabled={busy} onClick={() => void ask(() => answerNotice(notice, 'not_me'))}>
          {t('noticeNotMe')}
        </Button>
      </div>
    </Dialog>
  );
}
