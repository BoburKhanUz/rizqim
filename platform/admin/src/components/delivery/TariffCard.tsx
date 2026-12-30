'use client';

import { useState, type FormEvent } from 'react';
import { Plus, X } from 'lucide-react';
import { Button, Card, Field, fieldClass, FormError, IconButton, Section } from '@rizqim/ui';
import { useChangeZone, type FleetTariff, type FleetZone } from '@/lib/api/delivery';
import { ApiError } from '@/lib/api/client';
import { errorText } from '@/lib/errors';
import { when } from '@/lib/format';
import { uzs } from '../finance/financeModel';
import { useT } from '../I18nProvider';
import { exampleOf, percentOf, readTariff, tariffForm, type TariffField, type TariffForm } from './deliveryModel';

const NUMBERS = ['base', 'included', 'perKm', 'max', 'share'] as const;

// The prices of a zone, with what a way costs by them. A save is a new version; the old ones stay below, as orders were priced by them.
export function TariffCard({ zone, canManage, onDone }: { zone: FleetZone; canManage: boolean; onDone: (message: string) => void }) {
  const t = useT();
  const change = useChangeZone();
  const [form, setForm] = useState<TariffForm>(() => tariffForm(zone.tariffs[0]));
  // What is wrong shows once somebody pressed Save
  const [checked, setChecked] = useState(false);
  const { input, problems } = readTariff(form);
  const set = (next: Partial<TariffForm>) => setForm({ ...form, ...next });
  const problem = (field: TariffField) => (checked && problems[field] ? t(problems[field]) : undefined);
  const old = canManage ? zone.tariffs.slice(1) : zone.tariffs;

  const submit = (event: FormEvent) => {
    event.preventDefault();
    setChecked(true);
    if (input && !change.isPending) change.mutate({ kind: 'tariff', id: zone.id, input }, { onSuccess: () => onDone(t('delivery_saved')) });
  };
  const hours = (index: number, next: Partial<TariffForm['busyHours'][number]>) => set({ busyHours: form.busyHours.map((row, at) => (at === index ? { ...row, ...next } : row)) });

  const line = (tariff: FleetTariff) => {
    const text = t('delivery_tariffVersion', {
      time: when(tariff.created_at),
      base: uzs(tariff.base_fee),
      included: String(Number(tariff.included_km)).replace('.', ','),
      perKm: uzs(tariff.per_km_fee),
      max: uzs(tariff.max_fee),
      share: String(Number(tariff.courier_share)).replace('.', ','),
    });
    if (tariff.busy_hours.length === 0) return text;
    return `${text}, ${t('delivery_tariffBusy', { percent: percentOf(tariff.busy_factor), hours: tariff.busy_hours.map((row) => `${row.from}–${row.to}`).join(', ') })}`;
  };

  const example = input && exampleOf(input);
  const busy = input && input.busy_hours.length > 0 ? exampleOf(input, true) : null;

  return (
    <Section title={`${t('delivery_tariff')}: ${zone.name}`}>
      <Card className="flex flex-col gap-4">
        {canManage && (
          <form onSubmit={submit} noValidate aria-label={t('delivery_tariff')} className="flex flex-col gap-3">
            {NUMBERS.map((field) => (
              <Field key={field} label={t(`delivery_${field}`)} error={problem(field)}>
                {(control) => <input {...control} inputMode="decimal" autoComplete="off" className={fieldClass} value={form[field]} onChange={(event) => set({ [field]: event.target.value })} />}
              </Field>
            ))}
            {form.busyHours.map((row, index) => (
              <div key={index} className="flex items-center gap-2">
                <input type="time" aria-label={t('delivery_busyFrom')} className={fieldClass} value={row.from} onChange={(event) => hours(index, { from: event.target.value })} />
                <span aria-hidden="true">–</span>
                <input type="time" aria-label={t('delivery_busyTo')} className={fieldClass} value={row.to} onChange={(event) => hours(index, { to: event.target.value })} />
                <IconButton icon={X} label={t('delivery_busyRemove')} onClick={() => set({ busyHours: form.busyHours.filter((_, at) => at !== index) })} />
              </div>
            ))}
            <FormError message={problem('busyHours') ?? null} />
            {form.busyHours.length > 0 && (
              <Field label={t('delivery_busyPercent')} error={problem('busyPercent')}>
                {(control) => <input {...control} inputMode="numeric" autoComplete="off" className={fieldClass} value={form.busyPercent} onChange={(event) => set({ busyPercent: event.target.value })} />}
              </Field>
            )}
            <Button variant="ghost" icon={Plus} onClick={() => set({ busyHours: [...form.busyHours, { from: '', to: '' }] })}>
              {t('delivery_busyAdd')}
            </Button>
            {example && (
              <p className="rounded-control bg-surface-2 p-3 text-footnote text-fg" data-testid="tariff-example">
                {t('delivery_example', { km: example.km, fee: uzs(example.fee), courier: uzs(example.courier) })}
                {busy && ` ${t('delivery_exampleBusy', { fee: uzs(busy.fee), courier: uzs(busy.courier) })}`}
              </p>
            )}
            <FormError message={change.error ? firstProblem(change.error) ?? errorText(change.error, t) : null} />
            <Button type="submit" loading={change.isPending}>
              {t('delivery_tariffSave')}
            </Button>
            <p className="text-caption text-fg-muted">{t('delivery_tariffHint')}</p>
          </form>
        )}
        {old.length > 0 && (
          <details open={!canManage}>
            <summary className="cursor-pointer text-footnote font-bold text-fg-muted">{t(canManage ? 'delivery_tariffHistory' : 'delivery_tariff')}</summary>
            <ul className="mt-2 flex flex-col gap-2 text-footnote text-fg-muted">
              {old.map((tariff) => (
                <li key={tariff.version}>{line(tariff)}</li>
              ))}
            </ul>
          </details>
        )}
      </Card>
    </Section>
  );
}

// What the server says is wrong with the numbers, in its own words
const firstProblem = (error: unknown): string | undefined => (error instanceof ApiError ? Object.values(error.fields)[0]?.[0] : undefined);
