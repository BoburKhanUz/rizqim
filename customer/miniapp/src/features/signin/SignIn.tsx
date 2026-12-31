import { useState, type FormEvent, type ReactNode } from 'react';
import { ChevronRight, Lock, Send, User } from 'lucide-react';
import { LegalLink } from '../../components/LegalLink';
import { ActionBar, ShopButton, SoftNotice } from '../../components/look';
import { signinTexts, type SigninText } from '../../i18n/extra/signin';
import { legalLinks } from '../../lib/legalLinks';
import { PICTURES } from '../../pictures';
import { useBackLayer } from '../../platform/hooks';
import { useLanguageStore } from '../../store/languageStore';
import { phoneFieldClass, phoneInputClass } from './classes';
import { CodeForm } from './CodeForm';
import { keepFocus } from './keepFocus';
import { Help, LanguageSwitch, RichText, Screen } from './parts';
import type { ClosedReason } from './answers';
import type { SignInPort } from './port';
import { BrandLogo, Button, cx, Dialog, FormError } from './ui';
import { useSignInFlow, type SignInFlow, type Step } from './useSignInFlow';
import { useTyping } from './useTyping';
import { failureText, groupPhone, maskedPhone, monthText, phoneDigits } from './words';

interface SignInProps {
  port: SignInPort;
  /** Why the person is here again, if there is a reason to give. */
  farewell: 'left' | 'ended' | 'notMe' | 'erased' | 'notHeld' | null;
}

const FAREWELL: Record<NonNullable<SignInProps['farewell']>, SigninText> = { left: 'farewellLeft', ended: 'farewellEnded', notMe: 'farewellNotMe', erased: 'farewellErased', notHeld: 'farewellNotHeld' };

const HINTS = {
  phone: ['helpNumber', 'helpSms', 'helpLimit', 'helpApproval', 'helpAccount'],
  sms: ['helpNumber', 'helpSms', 'helpLimit', 'helpAccount'],
  bot: ['helpNumber', 'helpApproval', 'helpLimit', 'helpAccount'],
  approval: ['helpApproval', 'helpAccount'],
  claim: ['helpAccount'],
  choose: ['helpAccount'],
  closed: ['helpNumber', 'helpAccount'],
} as const;

const CLOSED: Record<ClosedReason, { title: SigninText; text: SigninText }> = {
  customer_app_off: { title: 'closedOffTitle', text: 'closedOffText' },
  platform_account: { title: 'closedPlatformTitle', text: 'closedPlatformText' },
  account_blocked: { title: 'closedBlockedTitle', text: 'closedBlockedText' },
};

/** The sign-in of the installed app, from the phone number to the session (docs/PHASE9_PLAN.md 3.1, 3.9). */
export function SignIn({ port, farewell }: SignInProps) {
  const flow = useSignInFlow(port);
  const { step, busy } = flow;
  // The system's back goes one step back, as the arrow does
  useBackLayer(step.name !== 'phone', () => {
    if (!busy) flow.toPhone();
  });
  const helpOn = (hints: keyof typeof HINTS, label?: SigninText) => <Help key={hints} hints={HINTS[hints]} supportUrl={port.supportUrl()} openUrl={port.openUrl} label={label} />;

  switch (step.name) {
    case 'phone':
      return <PhoneStep flow={flow} farewell={farewell} help={helpOn('phone')} />;
    case 'code':
      return step.channel === 'telegram' ? (
        <BotCodeStep flow={flow} botUrl={step.botUrl} openUrl={port.openUrl} listen={port.listenForCopiedCode} help={helpOn('bot')} />
      ) : (
        <SmsCodeStep flow={flow} listen={port.listenForCode} help={helpOn('sms', 'codeMissing')} />
      );
    case 'approval':
      return <ApprovalStep flow={flow} step={step} help={helpOn('approval')} />;
    case 'claim':
      return <ClaimStep flow={flow} step={step} help={helpOn('claim')} />;
    case 'choose':
      return <ChooseStep flow={flow} step={step} help={helpOn('choose')} />;
    case 'closed':
      return <ClosedStep flow={flow} reason={step.reason} help={helpOn('closed')} />;
  }
}

interface StepProps {
  flow: SignInFlow;
  help: ReactNode;
}

function useFailure(flow: SignInFlow): string | null {
  const t = signinTexts.use();
  const { failure, step } = flow;
  return failure ? failureText(t, failure, step.name === 'code' ? step.channel : 'sms') : null;
}

function PhoneStep({ flow, farewell, help }: StepProps & { farewell: SignInProps['farewell'] }) {
  const t = signinTexts.use();
  const { typing, tight } = useTyping();
  const error = useFailure(flow);
  const submit = (event: FormEvent) => {
    event.preventDefault();
    if (flow.phone.length === 9) void flow.sendCode();
  };
  return (
    <main className="mx-auto flex min-h-dvh w-full max-w-md flex-col overflow-x-clip pr-[var(--rz-inset-right)] pb-[var(--rz-keyboard,0px)] pl-[var(--rz-inset-left)]">
      {!typing && (
        // Lower on a low screen: the button stays on it
        <div className="relative -mr-[var(--rz-inset-right)] -ml-[var(--rz-inset-left)] box-content h-[clamp(172px,27.5dvh,232px)] shrink-0 overflow-hidden bg-sun pt-[var(--rz-page-top)] text-on-sun">
          <img src={PICTURES.plate} alt="" className="absolute top-[calc(var(--rz-page-top)-40px)] left-22 size-[330px] max-w-none" />
          <LanguageSwitch className="relative ml-[var(--rz-inset-left)] w-fit pt-2.5 pl-5" />
        </div>
      )}
      <div
        className={cx(
          'relative flex flex-col bg-page px-5',
          // With the keyboard open: as tall as what is left of the screen, so that the button ends right above the keyboard
          typing ? 'min-h-[calc(100dvh-var(--rz-keyboard,0px))] pt-[calc(var(--rz-page-top)+12px)]' : '-mt-7 rounded-t-panel pt-6.5',
        )}
      >
        {!typing && <BrandLogo className="mb-3.5" />}
        <h1 className={cx('font-extrabold break-words text-fg', tight ? 'text-heading' : typing ? 'text-screen' : 'text-hero')}>{t('promise')}</h1>
        {farewell && !error && !typing && (
          <SoftNotice role="status" className="mt-4">
            {t(FAREWELL[farewell])}
          </SoftNotice>
        )}
        <form onSubmit={submit} className={cx('flex flex-1 flex-col', typing ? 'mt-3' : 'mt-5.5')}>
          <PhoneField digits={flow.phone} onChange={flow.setPhone} readOnly={flow.busy} error={error} />
          <div className="sticky bottom-[var(--rz-keyboard,0px)] mt-auto bg-page pt-2 pb-3">
            <ShopButton type="submit" kind="main" fullWidth loading={flow.busy} disabled={flow.phone.length !== 9} onMouseDown={keepFocus}>
              {t('sendCode')}
            </ShopButton>
          </div>
        </form>
      </div>
      <div className="flex justify-center px-5">{help}</div>
      <div className="mt-auto px-7 pt-4 pb-[max(26px,calc(var(--rz-inset-bottom)+8px))]">
        <Consent />
      </div>
    </main>
  );
}

function PhoneField({ digits, onChange, readOnly, error }: { digits: string; onChange: (digits: string) => void; readOnly: boolean; error: string | null }) {
  const t = signinTexts.use();
  return (
    <div className="flex flex-col">
      <label htmlFor="signin-phone" className="mb-1.5 text-note font-semibold text-fg-muted">
        {t('phoneLabel')}
      </label>
      <div className={phoneFieldClass(Boolean(error))}>
        <span aria-hidden="true" className="flex items-center">
          +998
        </span>
        <input
          id="signin-phone"
          type="tel"
          inputMode="numeric"
          autoComplete="tel-national"
          enterKeyHint="next"
          placeholder="90 123 45 67"
          value={groupPhone(digits)}
          onChange={(event) => onChange(phoneDigits(event.target.value))}
          readOnly={readOnly}
          aria-invalid={error ? true : undefined}
          aria-describedby="signin-phone-note"
          // Clear of the button that stands over the page above the keyboard
          className={cx(phoneInputClass, 'scroll-mb-32')}
        />
      </div>
      <p id="signin-phone-note" role={error ? 'alert' : undefined} className={cx('mt-2 mb-2 text-note', error ? 'font-bold text-danger-soft-fg' : 'text-fg-muted')}>
        {error ?? t('phoneHint')}
      </p>
    </div>
  );
}

/** Using the app = accepting the Terms and the Privacy Policy: the Mini App's own sentence (components/ConsentNotice.tsx). */
function Consent() {
  const { t } = useLanguageStore();
  const links = legalLinks();
  const link = 'text-fg-muted underline underline-offset-2';
  return (
    <p className="text-center text-footnote text-fg-muted">
      <RichText
        text={t('consentNoticeApp')}
        nodes={{
          terms: <LegalLink href={links.terms} className={link}>{t('consentTermsLink')}</LegalLink>,
          privacy: <LegalLink href={links.privacy} className={link}>{t('consentPrivacyLink')}</LegalLink>,
        }}
      />
    </p>
  );
}

const Strong = ({ children }: { children: ReactNode }) => <strong className="font-bold whitespace-nowrap text-fg">{children}</strong>;

/** The bot has sent the code. To Telegram and back: this screen stays as it was left, the digits with it. */
function BotCodeStep({ flow, botUrl, openUrl, listen, help }: StepProps & { botUrl: string | null; openUrl: (url: string) => void; listen: SignInPort['listenForCopiedCode'] }) {
  const t = signinTexts.use();
  const { typing, tight } = useTyping();
  const error = useFailure(flow);
  return (
    <Screen
      title={t('botCodeTitle')}
      text={<RichText text={t('botCodeSent')} nodes={{ bot: <Strong>{t('botName')}</Strong> }} />}
      onBack={flow.toPhone}
      busy={flow.busy}
      help={help}
    >
      <CodeForm
        key="telegram"
        from="telegram"
        busy={flow.busy}
        error={error}
        refused={flow.failure?.code === 'codeWrong' || flow.failure?.code === 'codeExpired'}
        onCode={(code, handedOver) => void flow.verify(code, handedOver)}
        onEdit={flow.clearFailure}
        listen={listen}
        docked
      >
        {/* With the keyboard open both ways on share one line, so that neither is under it */}
        <div className={typing ? cx(tight ? 'mt-1' : 'mt-2.5', 'flex flex-wrap justify-between gap-x-4') : 'mt-6 flex flex-col items-start'}>
          {botUrl && (
            <ShopButton kind={typing ? 'link' : 'soft'} icon={typing ? undefined : Send} fullWidth={!typing} onMouseDown={keepFocus} onClick={() => openUrl(botUrl)}>
              {t('openTelegram')}
            </ShopButton>
          )}
          {!typing && <p className={cx('text-note text-fg-muted', botUrl && 'mt-5.5')}>{t('noTelegramHere')}</p>}
          <ShopButton kind="link" onMouseDown={keepFocus} onClick={() => void flow.codeBySms()} disabled={flow.busy}>
            {t(typing ? 'codeBySmsShort' : 'codeBySms')}
          </ShopButton>
        </div>
      </CodeForm>
    </Screen>
  );
}

function SmsCodeStep({ flow, listen, help }: StepProps & { listen: SignInPort['listenForCode'] }) {
  const t = signinTexts.use();
  const error = useFailure(flow);
  return (
    <Screen title={t('codeTitle')} text={<RichText text={t('codeSentTo')} nodes={{ phone: <Strong>{maskedPhone(flow.phone)}</Strong> }} />} onBack={flow.toPhone} busy={flow.busy}>
      <CodeForm
        key="sms"
        busy={flow.busy}
        error={error}
        resendAt={flow.resendAt}
        resent={flow.resent}
        onCode={(code) => void flow.verify(code)}
        onResend={() => void flow.resendCode()}
        onEdit={flow.clearFailure}
        listen={listen}
        docked
      >
        <div className="flex flex-wrap gap-x-6">
          <ShopButton kind="link" onClick={flow.toPhone} disabled={flow.busy}>
            {t('changeNumber')}
          </ShopButton>
          {help}
        </div>
      </CodeForm>
    </Screen>
  );
}

function ApprovalStep({ flow, step, help }: StepProps & { step: Extract<Step, { name: 'approval' }> }) {
  const t = signinTexts.use();
  const error = useFailure(flow);
  const [asking, setAsking] = useState(false);
  return (
    <Screen
      title={t('approvalTitle')}
      text={t('approvalText')}
      onBack={flow.toPhone}
      busy={flow.busy}
      help={help}
      focusTitle
      bar={
        <ActionBar>
          <ShopButton kind="soft" fullWidth loading={flow.busy} onClick={() => setAsking(true)}>
            {t('noTelegram')}
          </ShopButton>
        </ActionBar>
      }
    >
      <p className="mt-1.5 mb-3 flex h-[clamp(120px,24.5dvh,208px)] items-center justify-center rounded-panel bg-soft text-fg">
        <span className="sr-only">{t('approvalNumber', { number: step.matchCode })}</span>
        <span aria-hidden="true" className="text-[clamp(64px,12.3dvh,104px)] leading-none font-extrabold tabular-nums">
          {step.matchCode}
        </span>
      </p>
      <div className="flex flex-col gap-2.5 text-item leading-6">
        <p role="status" className="font-semibold text-fg">
          {t('approvalWaiting')}
        </p>
        <p className="text-fg-muted">{t('approvalWarning')}</p>
      </div>
      <FormError message={error} />
      <NewAccountQuestion
        open={asking}
        title={t('noTelegramTitle')}
        text={t('noTelegramText')}
        cancel={t('noTelegramCancel')}
        onCancel={() => setAsking(false)}
        onConfirm={() => {
          setAsking(false);
          void flow.withoutTelegram(step.token);
        }}
      />
    </Screen>
  );
}

function ClaimStep({ flow, step, help }: StepProps & { step: Extract<Step, { name: 'claim' }> }) {
  const t = signinTexts.use();
  const { language } = useLanguageStore();
  const error = useFailure(flow);
  const [asking, setAsking] = useState(false);
  return (
    <Screen
      icon={User}
      title={t('claimTitle')}
      text={step.month ? t('claimText', { month: monthText(step.month, language) }) : t('claimTextNoMonth')}
      onBack={flow.toPhone}
      busy={flow.busy}
      help={help}
      focusTitle
      bar={
        <ActionBar>
          <ShopButton kind="main" fullWidth loading={flow.busy} onClick={() => void flow.claim(step.token, 'mine')}>
            {t('claimMine')}
          </ShopButton>
          <ShopButton kind="soft" fullWidth disabled={flow.busy} onClick={() => setAsking(true)}>
            {t('claimNotMine')}
          </ShopButton>
        </ActionBar>
      }
    >
      {/* The number as it was typed here; of the account behind it only the month is known */}
      <div className="rounded-[20px] bg-soft p-4.5">
        <strong className="block text-headline font-bold text-fg">{maskedPhone(flow.phone)}</strong>
        <span className="text-body text-fg-muted">{t('claimHolds')}</span>
      </div>
      <FormError message={error} />
      <NewAccountQuestion
        open={asking}
        title={t('claimNotMineTitle')}
        text={t('claimNotMineText')}
        cancel={t('claimNotMineCancel')}
        onCancel={() => setAsking(false)}
        onConfirm={() => {
          setAsking(false);
          void flow.claim(step.token, 'not_mine');
        }}
      />
    </Screen>
  );
}

/** A new account cannot be undone by the person: what it will not hold is said before it is opened. */
function NewAccountQuestion({ open, title, text, cancel, onCancel, onConfirm }: { open: boolean; title: string; text: string; cancel: string; onCancel: () => void; onConfirm: () => void }) {
  const t = signinTexts.use();
  return (
    <Dialog open={open} variant="center" role="alertdialog" hideClose onClose={onCancel} title={title} description={text}>
      <div className="flex flex-col gap-2">
        <Button fullWidth onClick={onConfirm}>
          {t('noTelegramConfirm')}
        </Button>
        <Button variant="secondary" fullWidth onClick={onCancel} data-autofocus>
          {cancel}
        </Button>
      </div>
    </Dialog>
  );
}

function ChooseStep({ flow, step, help }: StepProps & { step: Extract<Step, { name: 'choose' }> }) {
  const t = signinTexts.use();
  const { language } = useLanguageStore();
  const error = useFailure(flow);
  return (
    <Screen title={t('chooseTitle')} text={t('chooseText')} onBack={flow.toPhone} busy={flow.busy} focusTitle footer={help}>
      <FormError message={error} />
      <ul className="flex flex-col gap-3">
        {step.accounts.map((account, index) => (
          <li key={account.ref}>
            <button
              type="button"
              disabled={flow.busy}
              onClick={() => void flow.choose(step.token, account.ref)}
              className="flex w-full cursor-pointer items-center gap-3.5 rounded-[20px] bg-soft p-4.5 text-left text-headline font-bold text-fg focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand disabled:opacity-60"
            >
              <User aria-hidden="true" className="size-6 shrink-0" />
              <span className="min-w-0 flex-1 break-words">
                {account.openedMonth ? t('chooseAccount', { month: monthText(account.openedMonth, language) }) : t('chooseAccountNoMonth', { number: index + 1 })}
              </span>
              <ChevronRight aria-hidden="true" className="size-5 shrink-0 text-fg-muted" />
            </button>
          </li>
        ))}
      </ul>
    </Screen>
  );
}

function ClosedStep({ flow, reason, help }: StepProps & { reason: ClosedReason }) {
  const t = signinTexts.use();
  return (
    <Screen
      icon={Lock}
      title={t(CLOSED[reason].title)}
      text={t(CLOSED[reason].text)}
      onBack={flow.toPhone}
      help={help}
      focusTitle
      bar={
        <ActionBar>
          <ShopButton kind="main" fullWidth onClick={flow.toPhone}>
            {t(reason === 'customer_app_off' ? 'tryAgain' : 'otherNumber')}
          </ShopButton>
        </ActionBar>
      }
    />
  );
}
