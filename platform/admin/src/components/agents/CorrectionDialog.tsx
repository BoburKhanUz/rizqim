'use client';

import { useState, type FormEvent } from 'react';
import { Button, Dialog, Field, fieldClass, FormError } from '@rizqim/ui';
import { keyAfter, useAgentMonth, useCorrectPay, type AgentDispute } from '@/lib/api/agents';
import { idempotencyKey } from '@/lib/api/orders';
import { errorText, fieldError } from '@/lib/errors';
import { useT } from '../I18nProvider';

// A sum written to an agent's pay by hand, or taken off it. The agent reads the reason; two people stand between it and the money
// (who writes it does not approve the list it is in). `dispute`: what it answers; `minus` and `place`: what is likely meant
export function CorrectionDialog({ agent, dispute, minus = false, place = dispute?.place, onClose, onDone }: { agent: { id: number; name: string }; dispute?: AgentDispute; minus?: boolean; place?: AgentDispute['place']; onClose: () => void; onDone: (message: string) => void }) {
  const t = useT();
  const correct = useCorrectPay(agent.id);
  const month = useAgentMonth(agent.id, dispute?.month);
  const [form, setForm] = useState({ minus, sum: '', place: place?.uuid ?? '', reason: '' });
  const [key, setKey] = useState(idempotencyKey);
  // Other words are another request
  const set = (change: Partial<typeof form>) => {
    setForm((previous) => ({ ...previous, ...change }));
    setKey(idempotencyKey());
  };
  const places = month.data?.pay.places ?? [];
  const named = place && !places.some(({ uuid }) => uuid === place.uuid) ? [place, ...places] : places;
  const sum = form.sum.replace(/\s/g, '');
  const ready = /^[1-9]\d{0,8}$/.test(sum) && form.reason.trim().length >= 3;
  const problem = (field: string) => fieldError(correct.error, field);

  const submit = (event: FormEvent) => {
    event.preventDefault();
    if (correct.isPending || !ready) return;
    correct.mutate(
      { input: { amount: form.minus ? `-${sum}` : sum, reason: form.reason.trim(), place_uuid: form.place || null, dispute_uuid: dispute?.uuid ?? null }, key },
      { onSuccess: ({ message }) => onDone(message), onError: (error) => setKey(keyAfter(key, error)) },
    );
  };

  return (
    <Dialog open title={t('agents_correctOf', { name: agent.name })} description={t('agents_correctText')} busy={correct.isPending} closeLabel={t('close')} onClose={onClose}>
      <form onSubmit={submit} className="flex flex-col gap-4">
        <Field label={t('agents_correctSign')}>
          {(control) => (
            <select {...control} className={fieldClass} value={form.minus ? 'minus' : 'plus'} onChange={(event) => set({ minus: event.target.value === 'minus' })}>
              <option value="plus">{t('agents_correctPlus')}</option>
              <option value="minus">{t('agents_correctMinus')}</option>
            </select>
          )}
        </Field>
        <Field label={t('agents_correctSum')} hint={t('agents_correctSumHint')} error={problem('amount')}>
          {(control) => <input {...control} data-autofocus required inputMode="numeric" maxLength={11} autoComplete="off" className={fieldClass} value={form.sum} onChange={(event) => set({ sum: event.target.value })} />}
        </Field>
        {named.length > 0 && (
          <Field label={t('agents_correctPlace')} error={problem('place_uuid')}>
            {(control) => (
              <select {...control} className={fieldClass} value={form.place} onChange={(event) => set({ place: event.target.value })}>
                <option value="">{t('agents_correctNoPlace')}</option>
                {named.map(({ uuid, name }) => (
                  <option key={uuid} value={uuid}>
                    {name}
                  </option>
                ))}
              </select>
            )}
          </Field>
        )}
        <Field label={t('agents_correctReason')} hint={t('agents_correctReasonHint')} error={problem('reason')}>
          {(control) => <textarea {...control} required minLength={3} maxLength={300} rows={2} className={fieldClass} value={form.reason} onChange={(event) => set({ reason: event.target.value })} />}
        </Field>
        <FormError message={correct.error && !['amount', 'place_uuid', 'reason'].some(problem) ? errorText(correct.error, t) : null} />
        <Button type="submit" loading={correct.isPending} disabled={!ready}>
          {t('agents_correctSave')}
        </Button>
      </form>
    </Dialog>
  );
}
