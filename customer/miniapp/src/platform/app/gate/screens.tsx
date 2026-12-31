// What stands before the app for a signed-in person, and the two windows over it. The layout is the sign-in's
// (features/signin/parts.tsx).
import { useRef, useState, type FormEvent, type ReactNode } from 'react';
import { Clock, CloudOff } from 'lucide-react';
import { formatDate, formatDateTime } from '@rizqim/ui';
import { ActionBar, ShopButton, TextField } from '../../../components/look';
import type { Failure } from '../../../features/signin/answers';
import { CodeForm } from '../../../features/signin/CodeForm';
import { keepFocus } from '../../../features/signin/keepFocus';
import { useTyping } from '../../../features/signin/useTyping';
import { Help, RichText, Screen } from '../../../features/signin/parts';
import { BrandLogo, Button, Dialog, FormError, Spinner } from '../../../features/signin/ui';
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
    <ShopButton kind="link" disabled={disabled} onClick={() => void endSession()}>
      {t('signOut')}
    </ShopButton>
  );
}

export function Opening() {
  const t = signinTexts.use();
  return (
    <div role="status" className="flex min-h-dvh items-center justify-center p-inset-screen text-fg">
      <Spinner className="size-8" />
      <span className="sr-only">{t('loading')}</span>
    </div>
  );
}

export function UnreachableScreen() {
  const t = signinTexts.use();
  return (
    <Screen
      icon={CloudOff}
      title={t('unreachableTitle')}
      text={t('unreachableText')}
      focusTitle
      bar={
        <ActionBar>
          <ShopButton kind="main" fullWidth onClick={() => void startSession()}>
            {t('tryAgain')}
          </ShopButton>
          <SignOutButton />
        </ActionBar>
      }
    />
  );
}

export function UpdateScreen({ onOrders }: { onOrders?: () => void }) {
  const t = signinTexts.use();
  const storeUrl = useAppConfig((config) => config.storeUrl);
  return (
    <Screen
      mark={<BrandLogo mark className="[&>svg]:h-25 [&>svg]:w-28" />}
      title={t('outdatedTitle')}
      text={t('outdatedText')}
      help={<Help hints={['helpAccount']} supportUrl={supportUrl()} openUrl={openUrl} />}
      focusTitle
      bar={
        (storeUrl || onOrders) && (
          <ActionBar>
            {storeUrl && (
              <ShopButton kind="main" fullWidth onClick={() => openUrl(storeUrl)}>
                {t('outdatedUpdate')}
              </ShopButton>
            )}
            {onOrders && (
              <>
                <ShopButton kind="soft" fullWidth onClick={onOrders}>
                  {t('outdatedOrders')}
                </ShopButton>
                <p className="text-center text-footnote text-fg-muted">{t('outdatedOrdersText')}</p>
              </>
            )}
          </ActionBar>
        )
      }
    />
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
      mark={
        <span className="flex size-29 items-center justify-center rounded-full bg-soft text-fg">
          <Clock aria-hidden="true" className="size-14" />
        </span>
      }
      title={t('deletionTitle')}
      text={
        <>
          <p>{debtUntil ? t('deletionHeldCourierDebtOn', { date: formatDate(debtUntil, language) }) : held ? t(held) : deletion.executeAfter ? <RichText text={t('deletionOn')} nodes={{ date: <strong className="font-bold text-fg">{formatDate(deletion.executeAfter, language)}</strong> }} /> : t('deletionNoDate')}</p>
          <p className="mt-3">{t('deletionLocked')}</p>
        </>
      }
      help={<Help hints={['helpAccount']} supportUrl={supportUrl()} openUrl={openUrl} />}
      busy={busy}
      focusTitle
      bar={
        <ActionBar>
          <ShopButton kind="main" fullWidth loading={busy} onClick={() => void ask(cancelDeletion)}>
            {t('deletionCancel')}
          </ShopButton>
          <SignOutButton disabled={busy} />
        </ActionBar>
      }
    >
      <FormError message={error} />
    </Screen>
  );
}

export function NameScreen() {
  const t = signinTexts.use();
  const { typing } = useTyping();
  const [name, setName] = useState('');
  const { busy, error, ask, clear } = useAsk();
  const done = nameAnswered;
  const submit = async (event: FormEvent) => {
    event.preventDefault();
    if (name.trim() && (await ask(() => saveName(name.trim())))) done();
  };
  return (
    <Screen title={t('nameTitle')} text={typing ? undefined : t('nameText')}>
      <form onSubmit={(event) => void submit(event)} className="flex flex-col">
        <TextField
          label={t('nameLabel')}
          error={error}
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
          className="min-h-15 font-semibold"
          autoFocus
        />
        <ActionBar>
          <ShopButton type="submit" kind="main" fullWidth loading={busy} disabled={name.trim() === ''} onMouseDown={keepFocus}>
            {t('nameSave')}
          </ShopButton>
          <ShopButton kind="link" disabled={busy} onClick={done} onMouseDown={keepFocus}>
            {t('nameSkip')}
          </ShopButton>
        </ActionBar>
      </form>
    </Screen>
  );
}

/**
 * "Get a code", then its field: for the account's own number, which is not typed. `docked`: a screen of its own, its main
 * button stands at the bottom. `out`: the way out of it, below.
 */
function ProofSteps({ docked = false, out }: { docked?: boolean; out: ReactNode }) {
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
    const start = (
      <ShopButton kind="main" fullWidth loading={busy} onClick={() => void send()}>
        {t('sendCode')}
      </ShopButton>
    );
    return (
      <div className="flex flex-col gap-3">
        <FormError message={error} />
        {docked ? (
          <ActionBar>
            {start}
            {out}
          </ActionBar>
        ) : (
          <>
            {start}
            {out}
          </>
        )}
      </div>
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
      docked={docked}
    >
      <div className={docked ? 'flex' : 'flex flex-col'}>{out}</div>
    </CodeForm>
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
  const { typing } = useTyping();
  return (
    <Screen
      title={t('proofOfferTitle')}
      text={
        <>
          <p>{t('proofForcedText', { phone })}</p>
          {!typing && <p className="mt-2">{t('proofLostNumber')}</p>}
        </>
      }
      help={<Help hints={['helpSms', 'helpLimit', 'helpAccount']} supportUrl={supportUrl()} openUrl={openUrl} />}
      focusTitle
    >
      <ProofSteps docked out={<SignOutButton />} />
    </Screen>
  );
}

export function ProofOffer() {
  const t = signinTexts.use();
  const phone = useOwnNumber();
  const later = () => snoozeProof(Date.now() + SNOOZE_MS);
  return (
    <Dialog open onClose={later} title={t('proofOfferTitle')} description={t('proofOfferText', { phone })}>
      <ProofSteps
        out={
          <ShopButton kind="link" onClick={later}>
            {t('later')}
          </ShopButton>
        }
      />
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
