import { useEffect, useState, type ChangeEvent, type FormEvent, type ReactNode } from 'react';
import { hapticFeedback } from '../lib/telegram';
import { showAlert } from '../lib/dialogs';
import { Button, cx, Dialog } from './ui';
import { ShopButton } from './look';
import { CodeBoxes } from '../features/signin/CodeBoxes';
import { phoneFieldClass, phoneInputClass } from '../features/signin/classes';
import { keepFocus } from '../features/signin/keepFocus';
import { useTyping } from '../features/signin/useTyping';
import { useLook } from '../lib/look';
import { getApiErrorMessage, getApiFieldError, logApiError } from '../lib/apiError';
import { getUzPhoneDigits, UZ_PHONE_PREFIX } from '../lib/phone';
import { useLanguageStore } from '../store/languageStore';
import api from '../services/api';
import type { SendCodeResponse, VerifyCodeResponse } from '../types';

interface PhoneVerificationModalProps {
  // Called with the full number (+998XXXXXXXXX) once the server accepted the SMS code.
  // By then the server has already saved the number on the account.
  onVerified: (fullPhone: string) => void;
  // Shows a close button (changing the phone from a profile page). The first-login prompt can't be dismissed.
  onClose?: () => void;
  // Number to start with, in any format
  initialPhone?: string;
  // SMS verification is off on the server: the phone step saves the number with this callback instead of sending a code
  saveWithoutVerification?: (fullPhone: string) => Promise<void>;
}

// The phone number dialog: the phone step, then the SMS code step. Without onClose (first sign-in) it cannot be dismissed.
export default function PhoneVerificationModal({ onVerified, onClose, initialPhone, saveWithoutVerification }: PhoneVerificationModalProps) {
  const { language } = useLanguageStore();
  const say = (uz: string, ru: string, en: string) => ({ uz, ru, en })[language];
  // The staff's profile opens it too, and keeps the shared look
  const shop = useLook() === 'shop';
  // A low phone with the keyboard open: the ways out share a row, so that none is under it
  const tight = useTyping().tight && shop;
  const [phone, setPhone] = useState(() => getUzPhoneDigits(initialPhone) ?? '');
  const [code, setCode] = useState('');
  const [step, setStep] = useState<'phone' | 'code'>('phone');
  const [isSubmitting, setIsSubmitting] = useState(false);
  const [countdown, setCountdown] = useState(60);

  const isChange = !!onClose;

  useEffect(() => {
    let timer: ReturnType<typeof setTimeout> | undefined;
    if (step === 'code' && countdown > 0) {
      timer = setTimeout(() => setCountdown(countdown - 1), 1000);
    }
    return () => clearTimeout(timer);
  }, [step, countdown]);

  const handleSendCode = async (e: FormEvent) => {
    e.preventDefault();
    const cleanPhone = phone.replace(/\D/g, '');
    if (cleanPhone.length !== 9) {
      void showAlert(say('Iltimos, 9 xonali telefon raqamingizni kiriting!', 'Пожалуйста, введите 9-значный номер телефона!', 'Enter the 9 digits of your phone number.'));
      return;
    }

    const fullPhone = `${UZ_PHONE_PREFIX}${cleanPhone}`;
    hapticFeedback('medium');

    try {
      setIsSubmitting(true);

      if (!saveWithoutVerification) {
        const response = await api.post<SendCodeResponse>('/phone/send-code', { phone: fullPhone });
        if (response.data?.success) {
          // If in debug/local mode, show code in alert for developer convenience
          if (response.data.code) {
            void showAlert(`[DEBUG MODE] Tasdiqlash kodi: ${response.data.code}`);
          }
          setStep('code');
          setCountdown(60);
        } else {
          void showAlert(response.data?.message || say('Xatolik yuz berdi.', 'Произошла ошибка.', 'Something went wrong.'));
        }
      } else {
        // Direct save without SMS if not required
        await saveWithoutVerification(fullPhone);
      }
    } catch (err) {
      logApiError('Failed to send code or save phone number:', err);
      void showAlert(getApiFieldError(err, 'phone') || getApiErrorMessage(err) || say('Xatolik yuz berdi. Iltimos qaytadan urining.', 'Произошла ошибка. Пожалуйста, попробуйте еще раз.', 'Something went wrong. Please try again.'));
    } finally {
      setIsSubmitting(false);
    }
  };

  const handleVerifyCode = async (e: FormEvent) => {
    e.preventDefault();
    if (code.length !== 6) {
      void showAlert(say('Iltimos, 6 xonali kodni kiriting!', 'Пожалуйста, введите 6-значный код!', 'Enter the 6-digit code.'));
      return;
    }

    const cleanPhone = phone.replace(/\D/g, '');
    const fullPhone = `${UZ_PHONE_PREFIX}${cleanPhone}`;
    hapticFeedback('medium');

    try {
      setIsSubmitting(true);
      const response = await api.post<VerifyCodeResponse>('/phone/verify-code', {
        phone: fullPhone,
        code: code
      });

      if (response.data?.success) {
        onVerified(fullPhone);
      } else {
        void showAlert(response.data?.message || say('Kod noto\'g\'ri.', 'Код неверный.', 'The code is wrong.'));
      }
    } catch (err) {
      logApiError('Failed to verify code:', err);
      void showAlert(getApiErrorMessage(err) || say('Kod noto\'g\'ri yoki muddati tugagan.', 'Код неверный или срок его действия истек.', 'The code is wrong or has expired.'));
    } finally {
      setIsSubmitting(false);
    }
  };

  const handleResendCode = async () => {
    if (countdown > 0) return;
    const cleanPhone = phone.replace(/\D/g, '');
    const fullPhone = `${UZ_PHONE_PREFIX}${cleanPhone}`;
    hapticFeedback('light');
    try {
      setIsSubmitting(true);
      const response = await api.post<SendCodeResponse>('/phone/send-code', { phone: fullPhone });
      if (response.data?.success) {
        if (response.data.code) {
          void showAlert(`[DEBUG MODE] Yangi tasdiqlash kodi: ${response.data.code}`);
        }
        setCountdown(60);
      }
    } catch (err) {
      void showAlert(getApiFieldError(err, 'phone') || getApiErrorMessage(err) || say('Kodni qayta yuborishda xatolik.', 'Не удалось отправить код снова.', 'The code could not be sent again.'));
    } finally {
      setIsSubmitting(false);
    }
  };

  const phoneTitle = isChange
    ? say('Yangi telefon raqam', 'Новый номер телефона', 'New phone number')
    : say('Telefon raqamingiz', 'Номер телефона', 'Phone number');
  const phoneText = isChange
    ? say('Telefon raqamini o\'zgartirish uchun yangi raqamingizga SMS orqali tasdiqlash kodi yuboriladi:', 'Для смены номера на новый номер будет отправлен SMS-код подтверждения:', 'To change the number, we will send a code to the new one by SMS:')
    : say('Buyurtmangiz tez va to\'g\'ri yetib borishi uchun telefon raqamingizni yozing:', 'Для быстрой доставки ваших заказов введите ваш номер телефона:', 'Enter your phone number so that your orders reach you quickly:');
  const codeText = say(`+998 ${phone.substring(0,2)} ${phone.substring(2,5)} ${phone.substring(5,7)} ${phone.substring(7,9)} raqamiga SMS kod yuborildi:`, `SMS код был отправлен на номер +998 ${phone}:`, `We sent a code by SMS to +998 ${phone}:`);

  const submit = (words: string, disabled: boolean) =>
    shop ? (
      <ShopButton type="submit" kind="main" fullWidth loading={isSubmitting} disabled={disabled} onMouseDown={keepFocus}>{words}</ShopButton>
    ) : (
      <Button type="submit" size="lg" fullWidth loading={isSubmitting} disabled={disabled}>{words}</Button>
    );
  const link = (words: ReactNode, onClick: () => void, staffClass?: string) =>
    shop ? (
      <ShopButton kind="link" onClick={onClick} onMouseDown={keepFocus} disabled={isSubmitting} className={tight ? 'min-w-0 text-left leading-5' : undefined}>{words}</ShopButton>
    ) : (
      <Button variant="ghost" onClick={onClick} disabled={isSubmitting} className={staffClass}>{words}</Button>
    );
  const codeField = {
    type: 'tel',
    autoComplete: 'one-time-code',
    placeholder: '123456',
    'aria-label': say('SMS kod', 'SMS-код', 'SMS code'),
    maxLength: 6,
    value: code,
    onChange: (e: ChangeEvent<HTMLInputElement>) => setCode(e.target.value.replace(/\D/g, '')),
    disabled: isSubmitting,
    'data-autofocus': true,
    autoFocus: true,
  } as const;

  return (
    <Dialog
      open
      variant="center"
      role={isChange ? 'dialog' : 'alertdialog'}
      hideClose={!isChange}
      busy={isSubmitting}
      onClose={() => {
        hapticFeedback('light');
        onClose?.();
      }}
      title={step === 'phone' ? phoneTitle : say('Tasdiqlash kodi', 'Код подтверждения', 'Confirmation code')}
      description={step === 'phone' ? phoneText : codeText}
    >
      {step === 'phone' ? (
        <form onSubmit={handleSendCode} className="flex flex-col gap-4">
          <div className={shop ? phoneFieldClass() : 'flex min-h-12 items-stretch gap-2 rounded-control border border-line bg-surface-2 px-3 focus-within:border-brand'}>
            <span className={shop ? 'flex items-center' : 'flex items-center border-r border-line pr-2 text-headline font-bold text-fg'}>+998</span>
            <input
              type="tel"
              inputMode="numeric"
              autoComplete="tel-national"
              placeholder="90 123 45 67"
              aria-label={say('Telefon raqam', 'Номер телефона', 'Phone number')}
              maxLength={9}
              value={phone}
              onChange={(e) => setPhone(e.target.value.replace(/\D/g, ''))}
              className={shop ? phoneInputClass : 'min-h-11 min-w-0 flex-1 border-none bg-transparent py-2 text-headline font-medium tracking-wide text-fg outline-none placeholder:text-fg-subtle'}
              disabled={isSubmitting}
              data-autofocus
            />
          </div>

          {submit(say('Tasdiqlash', 'Подтвердить', 'Confirm'), phone.length !== 9)}
        </form>
      ) : (
        <form onSubmit={handleVerifyCode} className={cx('flex flex-col', tight ? 'gap-2.5' : 'gap-4')}>
          {shop ? (
            <CodeBoxes {...codeField} />
          ) : (
            <input
              {...codeField}
              inputMode="numeric"
              className="min-h-12 w-full rounded-control border border-line bg-surface-2 px-3 text-center text-title font-bold tracking-[0.5em] text-fg outline-none placeholder:text-fg-subtle focus:border-brand"
            />
          )}

          {submit(say('Kodni tasdiqlash', 'Подтвердить код', 'Confirm the code'), code.length !== 6)}

          <div className={tight ? 'flex items-center justify-between gap-4 text-left' : 'flex flex-col items-center'}>
            {countdown > 0 ? (
              <span className="flex min-h-11 items-center text-footnote text-fg-muted">
                {say(`Kodni ${countdown} soniyadan keyin qayta olasiz`, `Повторная отправка через (${countdown}с)`, `Send again in ${countdown} s`)}
              </span>
            ) : (
              link(say('Kodni qayta yuborish', 'Отправить код еще раз', 'Send the code again'), () => void handleResendCode())
            )}

            {link(say('Raqamni o\'zgartirish', 'Изменить номер', 'Change the number'), () => setStep('phone'), 'text-fg-muted')}
          </div>
        </form>
      )}
    </Dialog>
  );
}
