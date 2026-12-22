'use client';

import { useState } from 'react';
import { Copy, Send } from 'lucide-react';
import { Button, Dialog, InlineError, Skeleton } from '@rizqim/ui';
import { useAccountReminder, useSendAccountReminder, type AccountReminder, type CustomerAccount, type ReminderRefusal } from '@rizqim/staff';
import { inZone } from '@/lib/storeTime';
import { useI18n } from '../I18nProvider';
import { errorText, reasonOf } from '../management/errors';
import { useBranchScope } from '../shell/BranchScope';

// "20.12, 14:05": day, month and time on the store's clock
export function reminderTime(iso: string): string {
  const at = inZone(iso, 'Asia/Tashkent');
  return at ? `${at.day.slice(8, 10)}.${at.day.slice(5, 7)}, ${at.time}` : '';
}

// The nasiya reminder of one account (U-1): the message as the server writes it, "Telegramga yuborish" and "Matndan nusxa
// olish" (for a debtor who has no Telegram: the manager sends it from their own messenger). The send button is hidden when
// the branch has reminders off; the copy stays.
export function ReminderDialog({ account, onClose }: { account: CustomerAccount; onClose: () => void }) {
  const { t, language } = useI18n();
  const scope = useBranchScope();
  const preview = useAccountReminder(account.uuid, scope.branchId);
  const send = useSendAccountReminder();
  const [result, setResult] = useState<{ tone: 'ok' | 'bad'; text: string } | null>(null);
  const data: AccountReminder | undefined = preview.data;

  const refusalText = (reason: ReminderRefusal) => t(`rem_reason_${reason}`);
  // The server's sentence is Uzbek and carries the date of the next send
  const reasonLine = data?.reason ? (language === 'uz' && data.reason_text ? data.reason_text : refusalText(data.reason)) : null;

  const doSend = () => {
    setResult(null);
    send.mutate(
      { uuid: account.uuid, branchId: scope.branchId },
      {
        onSuccess: () => setResult({ tone: 'ok', text: t('rem_sent') }),
        onError: (error) => {
          const reason = reasonOf(error);
          const known = language !== 'uz' && reason && ['debt_reminders_disabled', 'corporate_account', 'no_debt', 'no_phone', 'no_telegram', 'reminder_cooldown', 'quiet_hours', 'reminder_daily_limit'].includes(reason);
          setResult({ tone: 'bad', text: known ? refusalText(reason as ReminderRefusal) : errorText(error, t) });
        },
      },
    );
  };

  const copy = async () => {
    if (!data?.text) return;
    try {
      await navigator.clipboard.writeText(data.text);
      setResult({ tone: 'ok', text: t('rem_copied') });
    } catch {
      // The clipboard can be blocked; the text stays on the screen to select by hand
      setResult({ tone: 'bad', text: t('rem_copyFailed') });
    }
  };

  return (
    <Dialog
      open
      title={t('rem_title', { name: account.name })}
      closeLabel={t('mgmt_close')}
      busy={send.isPending}
      onClose={onClose}
      footer={
        <Button variant="secondary" onClick={onClose} disabled={send.isPending}>
          {t('mgmt_close')}
        </Button>
      }
    >
      <div className="flex flex-col gap-3">
        {preview.isError && !data ? (
          <InlineError title={t('rem_loadError')} message={errorText(preview.error, t)} retryLabel={t('retry')} retrying={preview.isFetching} onRetry={() => void preview.refetch()} />
        ) : !data ? (
          <Skeleton className="h-32 w-full" />
        ) : (
          <>
            {data.last_reminded_at && <p className="text-footnote text-fg-muted">{t('rem_last', { time: reminderTime(data.last_reminded_at) })}</p>}
            {data.text !== null && (
              <pre aria-label={t('rem_text')} className="whitespace-pre-wrap break-words rounded-control bg-surface-2 p-3 font-sans text-body text-fg">
                {data.text}
              </pre>
            )}
            {reasonLine && <p className="text-footnote font-bold text-fg-muted">{reasonLine}</p>}
          </>
        )}
        {result && (
          <p role={result.tone === 'bad' ? 'alert' : 'status'} className={result.tone === 'bad' ? 'rounded-control bg-danger-soft px-3 py-2.5 text-footnote font-bold text-danger-soft-fg' : 'rounded-control bg-success-soft px-3 py-2.5 text-footnote font-bold text-success-soft-fg'}>
            {result.text}
          </p>
        )}
        {data && (
          <div className="flex flex-wrap gap-3">
            {data.enabled && (
              <Button icon={Send} loading={send.isPending} disabled={!data.can_send || send.isPending || preview.isFetching} onClick={doSend}>
                {t('rem_send')}
              </Button>
            )}
            {data.text !== null && (
              <Button variant="secondary" icon={Copy} onClick={() => void copy()}>
                {t('rem_copy')}
              </Button>
            )}
          </div>
        )}
      </div>
    </Dialog>
  );
}
