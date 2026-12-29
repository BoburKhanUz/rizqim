'use client';

import { useState, type FormEvent } from 'react';
import { Button, Card, CardSkeletons, FormError, InlineError } from '@rizqim/ui';
import { dispatchErrorText, getApiErrorStatus, useDispatchSettings, useSaveDispatchSettings, type DispatchSettings, type DispatchSettingsChange } from '@rizqim/staff';
import type { MessageKey } from '@/i18n';
import { useI18n } from '../I18nProvider';
import { firstFieldError } from '../management/errors';
import { Check, NumberField, hasTiyin } from '../management/fields';
import { moneyToType, signOf, typedMoney } from './cash/money';
import { Part } from './parts';

// The courier settings of the store (staff.manage). The money settings (cash limit, courier pay, ending a shift with cash) are
// shown to somebody who also manages the couriers' cash (courier_cash.manage), the two about the location only where the couriers
// are tracked now (`courier_gps` of the answer: anywhere else they change nothing).

// Bounds of config/courier.php (the server checks them again), times shown in minutes
const NUMBERS = {
  offer_timeout_s: { min: 1, max: 15, per: 60, unit: 'cour_set_minutes' },
  max_active: { min: 1, max: 10, per: 1, unit: 'cour_set_pieces' },
  arrival_radius_m: { min: 50, max: 1000, per: 1, unit: 'cour_set_metres' },
  fail_wait_s: { min: 5, max: 20, per: 60, unit: 'cour_set_minutes' },
  fail_return_after_s: { min: 5, max: 60, per: 60, unit: 'cour_set_minutes' },
} as const satisfies Record<string, { min: number; max: number; per: number; unit: MessageKey }>;
type NumberKey = keyof typeof NUMBERS;
type InvalidKey = NumberKey | 'pay_amount' | 'cash_limit';
const NUMBER_KEYS = Object.keys(NUMBERS) as NumberKey[];

interface Form {
  offer_mode: DispatchSettings['offer_mode'];
  decline_enabled: boolean;
  confirmation: DispatchSettings['confirmation'];
  pickup_requires_ready: boolean;
  tracking_required: boolean;
  track_idle: boolean;
  numbers: Record<NumberKey, string>;
  end_shift_with_cash: DispatchSettings['end_shift_with_cash'];
  pay_mode: DispatchSettings['pay_mode'];
  // As typed: "200 000"
  pay_amount: string;
  cash_limit: string;
}

// What the person changed. The rest follows the saved settings as they are read, so another person's change is not undone.
type Edits = Partial<Omit<Form, 'numbers'>> & { numbers?: Partial<Form['numbers']> };

const formOf = (settings: DispatchSettings): Form => ({
  offer_mode: settings.offer_mode,
  decline_enabled: settings.decline_enabled,
  confirmation: settings.confirmation,
  pickup_requires_ready: settings.pickup_requires_ready,
  tracking_required: settings.tracking_required,
  track_idle: settings.track_idle,
  // A value set elsewhere may not be whole minutes: it is shown with its fraction and stays as it is until it is edited
  numbers: Object.fromEntries(NUMBER_KEYS.map((key) => [key, String(Math.round((settings[key] / NUMBERS[key].per) * 100) / 100)])) as Record<NumberKey, string>,
  end_shift_with_cash: settings.end_shift_with_cash,
  pay_mode: settings.pay_mode,
  pay_amount: moneyToType(settings.pay_amount),
  cash_limit: moneyToType(settings.cash_limit),
});

// The typed number in the server's unit, undefined when it is not a whole number within the bounds
function parsed(key: NumberKey, value: string): number | undefined {
  const { min, max, per } = NUMBERS[key];
  const number = /^\d{1,5}$/.test(value.trim()) ? Number(value.trim()) : NaN;
  return number >= min && number <= max ? number * per : undefined;
}

// Only what differs from the saved settings is sent, so two people changing different things do not undo each other
function changesOf(form: Form, saved: DispatchSettings): { change: DispatchSettingsChange; invalid: InvalidKey[]; tiyin: InvalidKey[] } {
  const before = formOf(saved);
  const change: DispatchSettingsChange = {};
  if (form.offer_mode !== before.offer_mode) change.offer_mode = form.offer_mode;
  if (form.decline_enabled !== before.decline_enabled) change.decline_enabled = form.decline_enabled;
  if (form.confirmation !== before.confirmation) change.confirmation = form.confirmation;
  if (form.pickup_requires_ready !== before.pickup_requires_ready) change.pickup_requires_ready = form.pickup_requires_ready;
  if (form.tracking_required !== before.tracking_required) change.tracking_required = form.tracking_required;
  if (form.track_idle !== before.track_idle) change.track_idle = form.track_idle;
  const invalid: InvalidKey[] = [];
  // Those of $invalid that are amounts, only not in whole so'm
  const tiyin: InvalidKey[] = [];
  for (const key of NUMBER_KEYS) {
    if (form.numbers[key].trim() === before.numbers[key]) continue;
    const value = parsed(key, form.numbers[key]);
    if (value === undefined) invalid.push(key);
    else change[key] = value;
  }
  if (form.end_shift_with_cash !== before.end_shift_with_cash) change.end_shift_with_cash = form.end_shift_with_cash;
  if (form.pay_mode !== before.pay_mode) change.pay_mode = form.pay_mode;
  // The answer has amounts as strings, the request takes them as numbers
  const limit = typedMoney(form.cash_limit);
  if (limit === null) invalid.push('cash_limit');
  else if (hasTiyin(Number(limit), saved.cash_limit)) tiyin.push('cash_limit');
  else if (Number(limit) !== Number(saved.cash_limit)) change.cash_limit = Number(limit);
  // The sum counts only where every delivery earns the same; there it has to be one
  if (form.pay_mode === 'per_delivery') {
    const amount = typedMoney(form.pay_amount);
    const touched = form.pay_mode !== before.pay_mode || form.pay_amount !== before.pay_amount;
    if (touched && (amount === null || signOf(amount) === 0)) invalid.push('pay_amount');
    else if (amount !== null && hasTiyin(Number(amount), saved.pay_amount)) tiyin.push('pay_amount');
    else if (amount !== null && Number(amount) !== Number(saved.pay_amount)) change.pay_amount = Number(amount);
  }
  return { change, invalid: [...invalid, ...tiyin], tiyin };
}

export function SettingsPanel({ manageCash, onDone }: { manageCash: boolean; onDone: (message: string | null) => void }) {
  const { t, language } = useI18n();
  const settings = useDispatchSettings();
  if (settings.isError && !settings.data) {
    return <InlineError title={t('loadErrorTitle')} message={dispatchErrorText(settings.error, language)} retryLabel={t('retry')} retrying={settings.isFetching} onRetry={() => void settings.refetch()} />;
  }
  if (!settings.data) return <CardSkeletons count={2} lines={4} label={t('loading')} />;
  return <SettingsForm saved={settings.data} manageCash={manageCash} onDone={onDone} />;
}

function SettingsForm({ saved, manageCash, onDone }: { saved: DispatchSettings; manageCash: boolean; onDone: (message: string | null) => void }) {
  const { t, language } = useI18n();
  const save = useSaveDispatchSettings();
  const [edited, setEdited] = useState<Edits>({});
  const [checked, setChecked] = useState(false);
  const before = formOf(saved);
  const form: Form = { ...before, ...edited, numbers: { ...before.numbers, ...edited.numbers } };
  const { change, invalid, tiyin } = changesOf(form, saved);
  const tracked = 'courier_gps' in saved && saved.courier_gps === true;
  const dirty = invalid.length > 0 || Object.keys(change).length > 0;

  const set = (part: Edits) => {
    onDone(null);
    setEdited({ ...edited, ...part, numbers: { ...edited.numbers, ...part.numbers } });
  };
  const number = (key: NumberKey, label: MessageKey, hint?: MessageKey) => {
    const { min, max, unit } = NUMBERS[key];
    const range = t('cour_set_range', { min, max });
    return (
      <NumberField
        label={t(label)}
        value={form.numbers[key]}
        inputMode="numeric"
        suffix={t(unit)}
        hint={hint ? `${t(hint)} (${range})` : range}
        error={checked && invalid.includes(key) ? range : undefined}
        onChange={(value) => set({ numbers: { [key]: value } })}
      />
    );
  };
  const submit = (event: FormEvent) => {
    event.preventDefault();
    setChecked(true);
    if (invalid.length > 0 || !dirty || save.isPending) return;
    save.mutate(change, {
      onSuccess: () => {
        setEdited({});
        setChecked(false);
        onDone(t('cour_set_saved'));
      },
    });
  };
  // The answer got lost, and the settings read since are what was asked for: it was saved
  const landed = save.isError && Object.entries(save.variables).every(([key, value]) => {
    const now = saved[key as keyof DispatchSettings];
    return now === value || (typeof now === 'string' && typeof value === 'number' && Number(now) === value);
  });
  const error = save.error && dirty && !landed ? (getApiErrorStatus(save.error) === 422 ? firstFieldError(save.error) : undefined) ?? dispatchErrorText(save.error, language) : null;

  return (
    <form onSubmit={submit} noValidate className="flex max-w-2xl flex-col gap-6">
      <p className="text-footnote text-fg-muted">{t('cour_set_intro')}</p>
      <Part title={t('cour_set_offers')}>
        <Card className="flex flex-col gap-4">
          <Choice name="offer_mode" legend={t('cour_set_offerMode')} options={(['assign', 'offer'] as const).map((id) => ({ id, label: t(`cour_set_offer_${id}`), text: t(`cour_set_offer_${id}Text`) }))} value={form.offer_mode} onChange={(value) => set({ offer_mode: value })} />
          {form.offer_mode === 'offer' && number('offer_timeout_s', 'cour_set_offerTimeout')}
          <Check checked={form.decline_enabled} onChange={(value) => set({ decline_enabled: value })} label={t('cour_set_decline')} />
          {number('max_active', 'cour_set_maxActive')}
          <Check checked={form.pickup_requires_ready} onChange={(value) => set({ pickup_requires_ready: value })} label={t('cour_set_ready')} hint={t('cour_set_readyText')} />
        </Card>
      </Part>
      <Part title={t('cour_set_handover')}>
        <Card className="flex flex-col gap-4">
          <Check checked={form.confirmation === 'code'} onChange={(value) => set({ confirmation: value ? 'code' : 'none' })} label={t('cour_set_code')} hint={`${t('cour_set_codeText')} ${t('cour_set_codeReopen')}`} />
          {number('arrival_radius_m', 'cour_set_radius')}
        </Card>
      </Part>
      <Part title={t('cour_set_fail')}>
        <Card className="flex flex-col gap-4">
          {number('fail_wait_s', 'cour_set_failWait', 'cour_set_failWaitHint')}
          {number('fail_return_after_s', 'cour_set_failReturn', 'cour_set_failReturnHint')}
        </Card>
      </Part>
      {tracked && (
        <Part title={t('cour_set_location')}>
          <Card className="flex flex-col gap-4">
            <Check checked={form.tracking_required} onChange={(value) => set({ tracking_required: value })} label={t('cour_set_trackRequired')} hint={t('cour_set_trackRequiredText')} />
            <Check checked={form.track_idle} onChange={(value) => set({ track_idle: value })} label={t('cour_set_trackIdle')} hint={t('cour_set_trackIdleText')} />
          </Card>
        </Part>
      )}
      {manageCash && (
        <Part title={t('cour_set_cash')}>
          <Card className="flex flex-col gap-6">
            <NumberField
              label={t('cour_set_cashLimit')}
              value={form.cash_limit}
              suffix={t('cour_set_moneyUnit')}
              hint={t('cour_set_cashLimitHint')}
              error={checked && invalid.includes('cash_limit') ? t(tiyin.includes('cash_limit') ? 'mgmt_wholeSom' : 'cour_cash_amountWrong') : undefined}
              onChange={(value) => set({ cash_limit: value })}
            />
            <Choice name="end_shift_with_cash" legend={t('cour_set_endShift')} options={(['warn', 'block'] as const).map((id) => ({ id, label: t(`cour_set_endShift_${id}`), text: t(`cour_set_endShift_${id}Text`) }))} value={form.end_shift_with_cash} onChange={(value) => set({ end_shift_with_cash: value })} />
            <div className="flex flex-col gap-3">
              <Choice name="pay_mode" legend={t('cour_set_pay')} options={(['none', 'per_delivery', 'delivery_fee'] as const).map((id) => ({ id, label: t(`cour_set_pay_${id}`), text: t(`cour_set_pay_${id}Text`) }))} value={form.pay_mode} onChange={(value) => set({ pay_mode: value })} />
              {form.pay_mode === 'per_delivery' && (
                <NumberField
                  label={t('cour_set_payAmount')}
                  value={form.pay_amount}
                  suffix={t('cour_set_moneyUnit')}
                  error={checked && invalid.includes('pay_amount') ? t(tiyin.includes('pay_amount') ? 'mgmt_wholeSom' : 'cour_set_payAmountWrong') : undefined}
                  onChange={(value) => set({ pay_amount: value })}
                />
              )}
              <p className="text-footnote text-fg-muted">{t('cour_set_payHint')}</p>
            </div>
          </Card>
        </Part>
      )}
      <FormError message={error} />
      {landed && !dirty && (
        <p role="status" className="text-footnote font-bold text-success-soft-fg">
          {t('cour_set_saved')}
        </p>
      )}
      <div className="flex flex-wrap items-center gap-3">
        <Button type="submit" loading={save.isPending} disabled={!dirty}>
          {t('mgmt_save')}
        </Button>
        {dirty && (
          <>
            <Button variant="secondary" disabled={save.isPending} onClick={() => setEdited({})}>
              {t('mgmt_cancel')}
            </Button>
            <span className="text-footnote text-fg-muted">{t('cour_set_unsaved')}</span>
          </>
        )}
      </div>
    </form>
  );
}

// One of a few, each with a line about what it means
function Choice<Id extends string>({ name, legend, options, value, onChange }: { name: string; legend: string; options: ReadonlyArray<{ id: Id; label: string; text: string }>; value: string; onChange: (id: Id) => void }) {
  return (
    <fieldset className="flex flex-col gap-1">
      <legend className="mb-1 text-footnote font-bold text-fg-muted">{legend}</legend>
      {options.map((option) => (
        <label key={option.id} className="flex min-h-11 cursor-pointer items-start gap-3 rounded-control py-2">
          <input type="radio" name={name} checked={value === option.id} onChange={() => onChange(option.id)} className="mt-0.5 size-5 shrink-0 accent-[var(--rz-brand)]" />
          <span className="flex min-w-0 flex-col">
            <span className="text-body text-fg">{option.label}</span>
            <span className="text-footnote text-fg-muted">{option.text}</span>
          </span>
        </label>
      ))}
    </fieldset>
  );
}
