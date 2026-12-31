import { useId, useState, type FormEvent } from 'react';
import { useNavigate } from 'react-router-dom';
import PhoneVerificationModal from '../../components/PhoneVerificationModal';
import { ActionBar, ShopButton, TextField, shopButtonClasses, softFieldClass } from '../../components/look';
import { useFullScreenPage } from '../../components/navigation/fullScreen';
import { useLeave } from '../../components/navigation/useLeave';
import { cx, PageHeader } from '../../components/ui';
import { profileTexts } from '../../i18n/extra/profile';
import { getApiFieldError, logApiError } from '../../lib/apiError';
import { showAlert } from '../../lib/dialogs';
import { classifyPhoneChange, getUzPhoneDigits } from '../../lib/phone';
import { hapticFeedback } from '../../lib/telegram';
import { platform } from '../../platform';
import { useKeyboard, useOffline } from '../../platform/hooks';
import api from '../../services/api';
import { useAuthStore } from '../../store/authStore';
import { useLanguageStore } from '../../store/languageStore';
import { maskedPhone } from '../signin/words';
import { Avatar } from './Avatar';

// The name and the number. The number is only shown until it is asked to be changed: the installed app signs in with it
// and has a page for that (PhonePage), in Telegram it is typed here and proved by an SMS code when the server wants it.
export function InfoPage() {
  const { t } = useLanguageStore();
  const tx = profileTexts.use();
  const navigate = useNavigate();
  const leave = useLeave('/profile');
  const { user, updateUser, smsVerificationRequired } = useAuthStore();
  const { offline } = useOffline();
  const keyboard = useKeyboard();
  const formId = useId();
  const [name, setName] = useState(user?.name || '');
  const [phone, setPhone] = useState(user?.phone || '');
  const [typesPhone, setTypesPhone] = useState(false);
  const [phoneError, setPhoneError] = useState('');
  const [saving, setSaving] = useState(false);
  const [verifying, setVerifying] = useState<string | null>(null);
  useFullScreenPage();

  const installed = platform.features.signOut;
  const phoneInForm = !installed && (typesPhone || !user?.phone);
  const digits = getUzPhoneDigits(user?.phone);

  // `phoneToSave` is null when the saved phone must stay untouched (it only changes through the SMS flow)
  const save = async (phoneToSave: string | null) => {
    setSaving(true);
    setPhoneError('');
    try {
      const fields = phoneToSave === null ? { name: name.trim() } : { name: name.trim(), phone: phoneToSave };
      const res = await api.post('/user/profile', fields);
      if (res.data?.success) {
        updateUser(fields);
        hapticFeedback('success');
        leave();
      }
    } catch (err) {
      logApiError('Failed to update profile:', err);
      hapticFeedback('error');
      const phoneMessage = getApiFieldError(err, 'phone');
      if (phoneMessage && phoneInForm) setPhoneError(phoneMessage);
      else void showAlert(phoneMessage || t('profileSaveError'));
    } finally {
      setSaving(false);
    }
  };

  const submit = async (event: FormEvent) => {
    event.preventDefault();
    if (!name.trim()) return;
    hapticFeedback('medium');
    setPhoneError('');
    if (!phoneInForm) return save(null);
    // SMS verification is off: everything is saved at once
    if (!smsVerificationRequired) return save(phone.trim());

    // On: the server takes a new number only after the SMS flow
    const change = classifyPhoneChange(phone, user?.phone);
    if (change.kind === 'invalid' || change.kind === 'cleared') {
      hapticFeedback('error');
      return setPhoneError(change.kind === 'invalid' ? t('profilePhoneInvalid') : t('profilePhoneCleared'));
    }
    if (change.kind === 'changed') return setVerifying(change.fullPhone);
    return save(null);
  };

  const phoneHint = (installed || smsVerificationRequired) && t('profilePhoneHint');

  return (
    <div className="px-5 pb-4 animate-fade-in">
      {verifying && (
        <PhoneVerificationModal
          initialPhone={verifying}
          onClose={() => setVerifying(null)}
          onVerified={(fullPhone) => {
            setVerifying(null);
            setPhone(fullPhone);
            updateUser({ phone: fullPhone }); // the server already saved it when the code was verified
            void save(null); // the name
          }}
        />
      )}

      <PageHeader title={t('profileInfo')} back />

      {/* While something is typed the picture goes: the fields and the button are on the screen together */}
      {!keyboard.open && (
        <div className="mt-2.5 flex flex-col items-center gap-2">
          <Avatar name={user?.name} className="size-[104px] text-[38px]" />
          {user?.telegram_username && <p className="text-note text-fg-muted select-text">@{user.telegram_username}</p>}
        </div>
      )}

      <form id={formId} onSubmit={(event) => void submit(event)} className="mt-5 flex flex-col gap-5">
        <TextField
          label={t('profileName')}
          type="text"
          required
          autoComplete="name"
          autoCapitalize="words"
          enterKeyHint="done"
          value={name}
          onChange={(event) => setName(event.target.value)}
        />
        {phoneInForm ? (
          <TextField
            label={t('profilePhone')}
            type="tel"
            autoComplete="tel"
            placeholder="+998901234567"
            value={phone}
            autoFocus={typesPhone}
            onChange={(event) => {
              setPhone(event.target.value);
              setPhoneError('');
            }}
            error={phoneError || undefined}
            hint={phoneHint}
          />
        ) : (
          <div className="flex flex-col gap-1.5">
            <span className="text-note font-semibold text-fg-muted">{t('profilePhone')}</span>
            <div className={cx(softFieldClass, 'flex flex-wrap items-center justify-between gap-x-3 py-0!')}>
              <span className="font-semibold select-text">{digits ? maskedPhone(digits) : user?.phone}</span>
              <button type="button" className={shopButtonClasses({ kind: 'link' })} onClick={() => (installed ? navigate('/profile/phone') : setTypesPhone(true))}>
                {tx('change')}
              </button>
            </div>
            {phoneHint && <p className="text-note text-fg-muted">{phoneHint}</p>}
          </div>
        )}
      </form>

      <ActionBar>
        <ShopButton kind="main" type="submit" form={formId} fullWidth loading={saving} disabled={offline}>
          {saving ? t('saving') : t('save')}
        </ShopButton>
      </ActionBar>
    </div>
  );
}
