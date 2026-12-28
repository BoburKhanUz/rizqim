'use client';

import { useState, type FormEvent } from 'react';
import { Button, Card, CardSkeletons, FormError, InlineError } from '@rizqim/ui';
import { dispatchErrorText, getApiErrorStatus, useDispatchSettings, useSaveDispatchSettings, type DispatchSettings, type DispatchSettingsChange } from '@rizqim/staff';
import type { MessageKey } from '@/i18n';
import { useI18n } from '../I18nProvider';
import { firstFieldError } from '../management/errors';
import { Check, NumberField } from '../management/fields';
import { Part } from './parts';

// The courier settings of the store (staff.manage). Only what the courier app already follows is offered: the money settings
// (cash limit, courier pay, ending a shift with cash) and the live map come with their own stages.

// Bounds of config/courier.php (the server checks them again), times shown in minutes
const NUMBERS = {
  offer_timeout_s: { min: 1, max: 15, per: 60, unit: 'cour_set_minutes' },
  max_active: { min: 1, max: 10, per: 1, unit: 'cour_set_pieces' },
  arrival_radius_m: { min: 50, max: 1000, per: 1, unit: 'cour_set_metres' },
  fail_wait_s: { min: 5, max: 20, per: 60, unit: 'cour_set_minutes' },
  fail_return_after_s: { min: 5, max: 60, per: 60, unit: 'cour_set_minutes' },
} as const satisfies Record<string, { min: number; max: number; per: number; unit: MessageKey }>;
type NumberKey = keyof typeof NUMBERS;
const NUMBER_KEYS = Object.keys(NUMBERS) as NumberKey[];

interface Form {
  offer_mode: DispatchSettings['offer_mode'];
  decline_enabled: boolean;
  confirmation: DispatchSettings['confirmation'];
  pickup_requires_ready: boolean;
  numbers: Record<NumberKey, string>;
}

// What the person changed. The rest follows the saved settings as they are read, so another person's change is not undone.
type Edits = Partial<Omit<Form, 'numbers'>> & { numbers?: Partial<Form['numbers']> };

const formOf = (settings: DispatchSettings): Form => ({
  offer_mode: settings.offer_mode,
  decline_enabled: settings.decline_enabled,
  confirmation: settings.confirmation,
  pickup_requires_ready: settings.pickup_requires_ready,
  // A value set elsewhere may not be whole minutes: it is shown with its fraction and stays as it is until it is edited
  numbers: Object.fromEntries(NUMBER_KEYS.map((key) => [key, String(Math.round((settings[key] / NUMBERS[key].per) * 100) / 100)])) as Record<NumberKey, string>,
});

// The typed number in the server's unit, undefined when it is not a whole number within the bounds
function parsed(key: NumberKey, value: string): number | undefined {
  const { min, max, per } = NUMBERS[key];
  const number = /^\d{1,5}$/.test(value.trim()) ? Number(value.trim()) : NaN;
  return number >= min && number <= max ? number * per : undefined;
}

// Only what differs from the saved settings is sent, so two people changing different things do not undo each other
function changesOf(form: Form, saved: DispatchSettings): { change: DispatchSettingsChange; invalid: NumberKey[] } {
  const before = formOf(saved);
  const change: DispatchSettingsChange = {};
  if (form.offer_mode !== before.offer_mode) change.offer_mode = form.offer_mode;
  if (form.decline_enabled !== before.decline_enabled) change.decline_enabled = form.decline_enabled;
  if (form.confirmation !== before.confirmation) change.confirmation = form.confirmation;
  if (form.pickup_requires_ready !== before.pickup_requires_ready) change.pickup_requires_ready = form.pickup_requires_ready;
  const invalid: NumberKey[] = [];
  for (const key of NUMBER_KEYS) {
    if (form.numbers[key].trim() === before.numbers[key]) continue;
    const value = parsed(key, form.numbers[key]);
    if (value === undefined) invalid.push(key);
    else change[key] = value;
  }
  return { change, invalid };
}

export function SettingsPanel({ onDone }: { onDone: (message: string | null) => void }) {
  const { t, language } = useI18n();
  const settings = useDispatchSettings();
  if (settings.isError && !settings.data) {
    return <InlineError title={t('loadErrorTitle')} message={dispatchErrorText(settings.error, language)} retryLabel={t('retry')} retrying={settings.isFetching} onRetry={() => void settings.refetch()} />;
  }
  if (!settings.data) return <CardSkeletons count={2} lines={4} label={t('loading')} />;
  return <SettingsForm saved={settings.data} onDone={onDone} />;
}

function SettingsForm({ saved, onDone }: { saved: DispatchSettings; onDone: (message: string | null) => void }) {
  const { t, language } = useI18n();
  const save = useSaveDispatchSettings();
  const [edited, setEdited] = useState<Edits>({});
  const [checked, setChecked] = useState(false);
  const before = formOf(saved);
  const form: Form = { ...before, ...edited, numbers: { ...before.numbers, ...edited.numbers } };
  const { change, invalid } = changesOf(form, saved);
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
  const landed = save.isError && Object.entries(save.variables).every(([key, value]) => saved[key as keyof DispatchSettings] === value);
  const error = save.error && dirty && !landed ? (getApiErrorStatus(save.error) === 422 ? firstFieldError(save.error) : undefined) ?? dispatchErrorText(save.error, language) : null;

  return (
    <form onSubmit={submit} noValidate className="flex max-w-2xl flex-col gap-6">
      <p className="text-footnote text-fg-muted">{t('cour_set_intro')}</p>
      <Part title={t('cour_set_offers')}>
        <Card className="flex flex-col gap-4">
          <fieldset className="flex flex-col gap-1">
            <legend className="mb-1 text-footnote font-bold text-fg-muted">{t('cour_set_offerMode')}</legend>
            {(['assign', 'offer'] as const).map((mode) => (
              <label key={mode} className="flex min-h-11 cursor-pointer items-start gap-3 rounded-control py-2">
                <input type="radio" name="offer_mode" checked={form.offer_mode === mode} onChange={() => set({ offer_mode: mode })} className="mt-0.5 size-5 shrink-0 accent-[var(--rz-brand)]" />
                <span className="flex min-w-0 flex-col">
                  <span className="text-body text-fg">{t(`cour_set_offer_${mode}`)}</span>
                  <span className="text-footnote text-fg-muted">{t(`cour_set_offer_${mode}Text`)}</span>
                </span>
              </label>
            ))}
          </fieldset>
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
