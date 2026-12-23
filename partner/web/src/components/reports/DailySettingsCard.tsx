'use client';

import { useState } from 'react';
import { Send } from 'lucide-react';
import { Button, Card, Field, fieldClass, FormError, formatDateTime, Notice, Skeleton, Switch, cx } from '@rizqim/ui';
import { getApiErrorMessage, getApiFieldError, isStaffApiError } from '@rizqim/staff';
import type { Translate } from '@/i18n';
import { useI18n } from '../I18nProvider';
import { useCan } from '../management/access';
import { useBranchScope } from '../shell/BranchScope';
import { useDailySettings, useSaveDailySettings, useSendDailyTest, type DailyRecipients, type DailySettings, type DailySettingsInput } from './dayApi';
import { isDay } from './period';

// The times the server accepts, as a fallback until it names them (send_times)
const FALLBACK_TIMES = ['20:00', '20:30', '21:00', '21:30', '22:00', '22:30', '23:00', '23:30', '00:00', '00:30', '01:00', '01:30', '02:00', '02:30', '03:00', '03:30', '04:00', '04:30', '05:00', '05:30', '06:00', '06:30', '07:00', '07:30', '08:00', '08:30', '09:00', '09:30', '10:00', '10:30', '11:00'];

export function testErrorMessage(error: unknown, t: Translate): string {
  if (isStaffApiError(error)) {
    if (error.reason === 'no_chat') return t('dr_set_testNoChat');
    if (error.reason === 'telegram_not_configured') return t('dr_set_testNoBot');
    return error.fieldError('date') ?? getApiErrorMessage(error) ?? t('dr_set_testFailed');
  }
  return t('dr_set_testFailed');
}

// Telegram settings of the daily report. The owner only (settings.manage): without it nothing is shown and nothing asked.
export function DailySettingsCard({ resendDate }: { resendDate: string }) {
  const access = useCan();
  const allowed = access.ready && access.can('settings.manage');
  const settings = useDailySettings(allowed);
  const { t } = useI18n();
  if (!allowed) return null;
  if (settings.isError && !settings.data) {
    return (
      <Card className="flex flex-col gap-2">
        <FormError message={getApiErrorMessage(settings.error) ?? t('dr_set_loadFailed')} />
        <div>
          <Button variant="secondary" loading={settings.isFetching} onClick={() => void settings.refetch()}>
            {t('retry')}
          </Button>
        </div>
      </Card>
    );
  }
  if (!settings.data) return <Skeleton className="h-64 w-full" />;
  // A1: the profit message is offered only to somebody who may see costs (the server refuses anybody else)
  return <SettingsForm settings={settings.data} resendDate={resendDate} canProfit={access.can('costs.view') || access.can('costs.manage')} />;
}

function SettingsForm({ settings, resendDate, canProfit }: { settings: DailySettings; resendDate: string; canProfit: boolean }) {
  const { t, language } = useI18n();
  const { branches } = useBranchScope();
  const [enabled, setEnabled] = useState(settings.enabled);
  const [time, setTime] = useState(settings.send_time);
  const [recipients, setRecipients] = useState<DailyRecipients>(settings.recipients === 'store_chat' ? 'store_chat' : 'owners');
  const [chosen, setChosen] = useState<number[]>(settings.branch_ids ?? []);
  const [profit, setProfit] = useState(settings.include_profit === true);
  // TODO(A3): replace with generated schema types. Shown and sent only when the server has the setting
  const serverLowStock = (settings as { include_low_stock?: boolean }).include_low_stock;
  const [lowStock, setLowStock] = useState(serverLowStock !== false);
  const [date, setDate] = useState(resendDate);
  const [notice, setNotice] = useState<string | null>(null);
  const save = useSaveDailySettings();
  const test = useSendDailyTest();
  const [testNotice, setTestNotice] = useState<{ tone: 'ok' | 'error'; text: string } | null>(null);

  const times = [...new Set([...(settings.send_times.length > 0 ? settings.send_times : FALLBACK_TIMES), settings.send_time])];
  const error = save.error;
  const field = (name: string) => getApiFieldError(error, name);
  const general = error && !['enabled', 'send_time', 'recipients', 'branch_ids', 'include_profit', 'include_low_stock'].some((name) => field(name)) ? (getApiErrorMessage(error) ?? t('dr_set_saveFailed')) : null;
  const noChat = recipients === 'store_chat' ? !settings.store_chat_linked && t('dr_set_noStoreChat') : settings.owners_with_telegram === 0 && t('dr_set_noOwnersTg');

  const submit = () => {
    setNotice(null);
    save.mutate(
      // include_profit is sent only by somebody who may change it: absent, the server keeps it as it is
      { enabled, send_time: time as DailySettingsInput['send_time'], recipients, branch_ids: chosen.length > 0 ? chosen : null, per_branch: settings.per_branch, ...(canProfit ? { include_profit: profit } : {}), ...(serverLowStock === undefined ? {} : { include_low_stock: lowStock }) } as DailySettingsInput,
      { onSuccess: () => setNotice(t('dr_set_saved')) },
    );
  };
  const send = (forDate: string | null) => {
    setTestNotice(null);
    test.mutate(forDate, {
      onSuccess: (data) => setTestNotice({ tone: 'ok', text: t('dr_set_testDone', { date: data.business_date, chats: data.chats }) }),
      onError: (failure) => setTestNotice({ tone: 'error', text: testErrorMessage(failure, t) }),
    });
  };

  return (
    <Card className="flex flex-col gap-4" role="region" aria-label={t('dr_set_title')}>
      <div>
        <h2 className="text-headline font-bold text-fg">{t('dr_set_title')}</h2>
        <p className="text-footnote text-fg-muted">{t('dr_set_text')}</p>
      </div>
      <Notice message={notice} />
      <FormError message={general} />

      <div className="flex items-center justify-between gap-3">
        <span className="text-body font-medium text-fg">{t('dr_set_enabled')}</span>
        <Switch checked={enabled} onChange={setEnabled} label={t('dr_set_enabled')} />
      </div>
      {field('enabled') && <p role="alert" className="text-footnote font-bold text-danger-soft-fg">{field('enabled')}</p>}

      <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <Field label={t('dr_set_time')} hint={t('dr_set_timeHint', { zone: settings.timezone })} error={field('send_time')}>
          {(props) => (
            <select {...props} className={cx(fieldClass, 'w-auto')} value={time} onChange={(event) => setTime(event.target.value)}>
              {times.map((option) => (
                <option key={option} value={option}>
                  {option}
                </option>
              ))}
            </select>
          )}
        </Field>
        <Field label={t('dr_set_recipients')} error={field('recipients')}>
          {(props) => (
            <select {...props} className={fieldClass} value={recipients} onChange={(event) => setRecipients(event.target.value as DailyRecipients)}>
              <option value="owners">{t('dr_set_owners')}</option>
              <option value="store_chat">{t('dr_set_storeChat')}</option>
            </select>
          )}
        </Field>
      </div>
      {noChat && <p className="text-footnote font-bold text-warning-soft-fg">{noChat}</p>}

      {branches.length > 1 && (
        <fieldset className="flex flex-col gap-2">
          <legend className="text-footnote font-bold text-fg-muted">{t('dr_set_branches')}</legend>
          <div className="flex flex-wrap gap-x-5 gap-y-1">
            {branches.map((branch) => (
              <label key={branch.id} className="flex min-h-11 cursor-pointer items-center gap-2 text-body text-fg">
                <input
                  type="checkbox"
                  className="size-5 accent-[var(--color-brand)]"
                  checked={chosen.includes(branch.id)}
                  onChange={(event) => setChosen((current) => (event.target.checked ? [...current, branch.id] : current.filter((id) => id !== branch.id)))}
                />
                {branch.name}
              </label>
            ))}
          </div>
          <p className={cx('text-footnote', field('branch_ids') ? 'font-bold text-danger-soft-fg' : 'text-fg-muted')} role={field('branch_ids') ? 'alert' : undefined}>
            {field('branch_ids') ?? t('dr_set_branchesHint')}
          </p>
        </fieldset>
      )}

      {canProfit && (
        <div className="flex flex-col gap-1">
          <div className="flex items-center justify-between gap-3">
            <span className="text-body font-medium text-fg">{t('dr_set_profit')}</span>
            <Switch checked={profit} onChange={setProfit} label={t('dr_set_profit')} />
          </div>
          <p className={cx('text-footnote', field('include_profit') ? 'font-bold text-danger-soft-fg' : 'text-fg-muted')} role={field('include_profit') ? 'alert' : undefined}>
            {field('include_profit') ?? t('dr_set_profitHint')}
          </p>
        </div>
      )}

      {serverLowStock !== undefined && (
        <div className="flex flex-col gap-1">
          <div className="flex items-center justify-between gap-3">
            <span className="text-body font-medium text-fg">{t('dr_set_lowStock')}</span>
            <Switch checked={lowStock} onChange={setLowStock} label={t('dr_set_lowStock')} />
          </div>
          <p className={cx('text-footnote', field('include_low_stock') ? 'font-bold text-danger-soft-fg' : 'text-fg-muted')} role={field('include_low_stock') ? 'alert' : undefined}>
            {field('include_low_stock') ?? t('dr_set_lowStockHint')}
          </p>
        </div>
      )}

      <div className="flex flex-col gap-0.5 text-footnote text-fg-muted">
        {settings.next_due_at && <p>{t('dr_set_next', { at: formatDateTime(settings.next_due_at, language) })}</p>}
        {settings.paused && <p className="font-bold text-warning-soft-fg">{t('dr_set_paused', { reason: settings.paused })}</p>}
        {settings.last_error && <p className="font-bold text-danger-soft-fg">{t('dr_set_lastError', { error: settings.last_error })}</p>}
        {settings.last_run && <p>{t('dr_set_lastRun', { date: settings.last_run.business_date, status: settings.last_run.status })}</p>}
      </div>

      <div>
        <Button loading={save.isPending} onClick={submit}>
          {t('dr_set_save')}
        </Button>
      </div>

      <div className="flex flex-col gap-3 border-t border-line pt-4">
        <p className="text-footnote text-fg-muted">{t('dr_set_testHint')}</p>
        <div className="flex flex-wrap items-end gap-3">
          <Button variant="secondary" icon={Send} loading={test.isPending && test.variables === null} disabled={test.isPending} onClick={() => send(null)}>
            {t('dr_set_test')}
          </Button>
          <Field label={t('dr_set_resendDate')}>{(props) => <input {...props} type="date" className={cx(fieldClass, 'w-auto')} value={date} onChange={(event) => setDate(event.target.value)} />}</Field>
          <Button variant="secondary" icon={Send} loading={test.isPending && test.variables !== null} disabled={test.isPending || !isDay(date)} onClick={() => send(date)}>
            {t('dr_set_resend')}
          </Button>
        </div>
        {testNotice && (
          <p role={testNotice.tone === 'error' ? 'alert' : 'status'} className={cx('text-footnote font-bold', testNotice.tone === 'error' ? 'text-danger-soft-fg' : 'text-success-soft-fg')}>
            {testNotice.text}
          </p>
        )}
      </div>
    </Card>
  );
}
