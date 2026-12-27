import { Fragment, useState, type FormEvent, type ReactNode } from 'react';
import { BrandLogo, Button, Dialog, FormError, Spinner } from './ui';
import { LegalLink } from '../../components/LegalLink';
import { signinTexts, type SigninText } from '../../i18n/extra/signin';
import { legalLinks } from '../../lib/legalLinks';
import { useBackLayer } from '../../platform/hooks';
import { useLanguageStore } from '../../store/languageStore';
import { CodeForm } from './CodeForm';
import { BackLine, Help, LanguageSwitch, Screen } from './parts';
import type { ClosedReason } from './answers';
import type { SignInPort } from './port';
import { useSignInFlow, type SignInFlow, type Step } from './useSignInFlow';
import { failureText, groupPhone, maskedPhone, monthText, phoneDigits } from './words';

interface SignInProps {
  port: SignInPort;
  /** Why the person is here again, if there is a reason to give. */
  farewell: 'left' | 'ended' | 'notMe' | 'erased' | 'notHeld' | null;
}

const FAREWELL: Record<NonNullable<SignInProps['farewell']>, SigninText> = { left: 'farewellLeft', ended: 'farewellEnded', notMe: 'farewellNotMe', erased: 'farewellErased', notHeld: 'farewellNotHeld' };

const HINTS: Record<Step['name'], readonly SigninText[]> = {
  phone: ['helpNumber', 'helpLimit', 'helpAccount'],
  code: ['helpNumber', 'helpSms', 'helpLimit', 'helpAccount'],
  approval: ['helpApproval', 'helpAccount'],
  claim: ['helpAccount'],
  choose: ['helpAccount'],
  closed: ['helpNumber', 'helpAccount'],
};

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
  const help = <Help hints={HINTS[step.name]} supportUrl={port.supportUrl()} openUrl={port.openUrl} />;

  switch (step.name) {
    case 'phone':
      return <PhoneStep flow={flow} farewell={farewell} help={help} />;
    case 'code':
      return <CodeStep flow={flow} port={port} help={help} />;
    case 'approval':
      return <ApprovalStep flow={flow} step={step} help={help} />;
    case 'claim':
      return <ClaimStep flow={flow} step={step} help={help} />;
    case 'choose':
      return <ChooseStep flow={flow} step={step} help={help} />;
    case 'closed':
      return <ClosedStep flow={flow} reason={step.reason} help={help} />;
  }
}

interface StepProps {
  flow: SignInFlow;
  help: ReactNode;
}

function useFailure(flow: SignInFlow): string | null {
  const t = signinTexts.use();
  return flow.failure ? failureText(t, flow.failure) : null;
}

function PhoneStep({ flow, farewell, help }: StepProps & { farewell: SignInProps['farewell'] }) {
  const t = signinTexts.use();
  const error = useFailure(flow);
  const submit = (event: FormEvent) => {
    event.preventDefault();
    if (flow.phone.length === 9) void flow.sendCode();
  };
  return (
    <Screen
      title={t('appTitle')}
      text={t('promise')}
      top={<LanguageSwitch />}
      brand={
        <span aria-hidden="true">
          <BrandLogo />
        </span>
      }
      footer={
        <>
          {help}
          <Consent />
        </>
      }
    >
      {farewell && !error && (
        <p role="status" className="rounded-control bg-surface-2 px-3 py-2.5 text-footnote font-medium text-fg">
          {t(FAREWELL[farewell])}
        </p>
      )}
      <form onSubmit={submit} className="flex flex-col gap-3">
        <PhoneField digits={flow.phone} onChange={flow.setPhone} readOnly={flow.busy} error={error} />
        <Button type="submit" size="lg" fullWidth className="py-2" loading={flow.busy} disabled={flow.phone.length !== 9}>
          {t('sendCode')}
        </Button>
      </form>
    </Screen>
  );
}

function PhoneField({ digits, onChange, readOnly, error }: { digits: string; onChange: (digits: string) => void; readOnly: boolean; error: string | null }) {
  const t = signinTexts.use();
  return (
    <div className="flex flex-col gap-1.5">
      <label htmlFor="signin-phone" className="text-footnote font-bold text-fg-muted">
        {t('phoneLabel')}
      </label>
      <div className="flex min-h-13 items-stretch gap-2 rounded-control border border-line bg-surface-2 px-3 focus-within:border-brand">
        <span aria-hidden="true" className="flex items-center text-headline font-bold text-fg">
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
          className="min-w-0 flex-1 border-none bg-transparent py-2 text-headline font-medium text-fg outline-none placeholder:text-fg-subtle"
        />
      </div>
      <p id="signin-phone-note" role={error ? 'alert' : undefined} className={error ? 'text-footnote font-bold text-danger-soft-fg' : 'text-footnote text-fg-muted'}>
        {error ?? t('phoneHint')}
      </p>
    </div>
  );
}

/** Using the app = accepting the Terms and the Privacy Policy: the Mini App's own sentence (components/ConsentNotice.tsx). */
function Consent() {
  const { t } = useLanguageStore();
  const links = legalLinks();
  const link = 'font-medium text-fg underline underline-offset-2';
  const nodes: Record<string, ReactNode> = {
    '{{terms}}': <LegalLink href={links.terms} className={link}>{t('consentTermsLink')}</LegalLink>,
    '{{privacy}}': <LegalLink href={links.privacy} className={link}>{t('consentPrivacyLink')}</LegalLink>,
  };
  return (
    <p className="text-center text-caption text-fg-muted">
      {t('consentNoticeApp')
        .split(/(\{\{\w+\}\})/)
        .map((part, index) => (
          <Fragment key={index}>{nodes[part] ?? part}</Fragment>
        ))}
    </p>
  );
}

function CodeStep({ flow, port, help }: StepProps & { port: SignInPort }) {
  const t = signinTexts.use();
  const error = useFailure(flow);
  return (
    <Screen
      title={t('codeTitle')}
      text={
        <>
          <p>{t('codeSentTo', { phone: maskedPhone(flow.phone) })}</p>
          <Button variant="ghost" className="-ml-4" onClick={flow.toPhone} disabled={flow.busy}>
            {t('changeNumber')}
          </Button>
        </>
      }
      top={<BackLine onBack={flow.toPhone} disabled={flow.busy} />}
      footer={help}
    >
      <CodeForm
        busy={flow.busy}
        error={error}
        resendAt={flow.resendAt}
        resent={flow.resent}
        onCode={(code) => void flow.verify(code)}
        onResend={() => void flow.resendCode()}
        onEdit={flow.clearFailure}
        listen={port.listenForCode}
      />
    </Screen>
  );
}

function ApprovalStep({ flow, step, help }: StepProps & { step: Extract<Step, { name: 'approval' }> }) {
  const t = signinTexts.use();
  const error = useFailure(flow);
  const [asking, setAsking] = useState(false);
  return (
    <Screen title={t('approvalTitle')} text={t('approvalText')} top={<BackLine onBack={flow.toPhone} disabled={flow.busy} />} footer={help} focusTitle>
      <p className="rounded-card bg-brand-soft py-4 text-center text-brand-soft-fg">
        <span className="sr-only">{t('approvalNumber', { number: step.matchCode })}</span>
        <span aria-hidden="true" className="text-[56px] font-extrabold leading-none tabular-nums tracking-wide">
          {step.matchCode}
        </span>
      </p>
      <p className="text-footnote font-medium text-fg">{t('approvalWarning')}</p>
      <div role="status" className="flex items-start gap-2 text-footnote text-fg-muted">
        <Spinner className="mt-0.5 size-4" />
        <span>{t('approvalWaiting')}</span>
      </div>
      <FormError message={error} />
      <Button variant="secondary" size="lg" fullWidth className="py-2" loading={flow.busy} onClick={() => setAsking(true)}>
        {t('noTelegram')}
      </Button>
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
      title={t('claimTitle')}
      text={step.month ? t('claimText', { month: monthText(step.month, language) }) : t('claimTextNoMonth')}
      top={<BackLine onBack={flow.toPhone} disabled={flow.busy} />}
      footer={help}
      focusTitle
    >
      <FormError message={error} />
      <div className="flex flex-col gap-3">
        <Button size="lg" fullWidth className="py-2" loading={flow.busy} onClick={() => void flow.claim(step.token, 'mine')}>
          {t('claimMine')}
        </Button>
        <Button variant="secondary" size="lg" fullWidth className="py-2" disabled={flow.busy} onClick={() => setAsking(true)}>
          {t('claimNotMine')}
        </Button>
      </div>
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
    <Screen title={t('chooseTitle')} text={t('chooseText')} top={<BackLine onBack={flow.toPhone} disabled={flow.busy} />} footer={help} focusTitle>
      <FormError message={error} />
      <ul className="flex flex-col gap-3">
        {step.accounts.map((account, index) => (
          <li key={account.ref}>
            <Button variant="secondary" size="lg" fullWidth className="py-2" disabled={flow.busy} onClick={() => void flow.choose(step.token, account.ref)}>
              {account.openedMonth ? t('chooseAccount', { month: monthText(account.openedMonth, language) }) : t('chooseAccountNoMonth', { number: index + 1 })}
            </Button>
          </li>
        ))}
      </ul>
    </Screen>
  );
}

function ClosedStep({ flow, reason, help }: StepProps & { reason: ClosedReason }) {
  const t = signinTexts.use();
  return (
    <Screen title={t(CLOSED[reason].title)} text={t(CLOSED[reason].text)} top={<BackLine onBack={flow.toPhone} />} footer={help} focusTitle>
      <Button size="lg" fullWidth className="py-2" onClick={flow.toPhone}>
        {t(reason === 'customer_app_off' ? 'tryAgain' : 'otherNumber')}
      </Button>
    </Screen>
  );
}
