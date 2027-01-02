'use client';

import { useState, type FormEvent } from 'react';
import { Plus } from 'lucide-react';
import { Button, Dialog, Field, fieldClass, FormError, Pill } from '@rizqim/ui';
import { useAgentMonth, useSaveContract, type AgentContract } from '@/lib/api/agents';
import { errorText, fieldError } from '@/lib/errors';
import { dayMonth } from '@/lib/format';
import { LoadState } from '../delivery/LoadState';
import { useT } from '../I18nProvider';
import { CONTRACT_TONE, contractDays } from './agentsModel';

// The contracts of an agent, the newest first: a day that none of them covers earns nothing
export function ContractDialog({ agent, canManage, onClose, onDone }: { agent: { id: number; name: string }; canManage: boolean; onClose: () => void; onDone: (message: string) => void }) {
  const t = useT();
  const month = useAgentMonth(agent.id);
  const [typing, setTyping] = useState<AgentContract | 'new' | null>(null);
  const contracts = month.data?.contracts;
  if (typing) return <ContractForm agent={agent} contract={typing === 'new' ? null : typing} onClose={() => setTyping(null)} onDone={onDone} />;
  return (
    <Dialog open title={t('agents_contractOf', { name: agent.name })} closeLabel={t('close')} onClose={onClose}>
      {!contracts ? (
        <LoadState query={month} />
      ) : (
        <div className="flex flex-col gap-4">
          {contracts.length === 0 ? (
            <p className="text-body text-fg">{t('agents_contractsNone')}</p>
          ) : (
            <ul aria-label={t('agents_contract')} className="divide-y divide-line">
              {contracts.map((one) => (
                <li key={one.id} className="flex flex-wrap items-center gap-x-3 gap-y-2 py-3 first:pt-0">
                  <span className="flex min-w-48 flex-1 flex-col gap-0.5">
                    <span className="text-body font-bold text-fg [overflow-wrap:anywhere]">{t('agents_contractNumber', { kind: one.kind_label, number: one.number })}</span>
                    <span className="text-footnote text-fg-muted">{contractDays(one)}</span>
                    <span className="pt-1">
                      <Pill tone={CONTRACT_TONE[one.state]}>{one.state_label}</Pill>
                    </span>
                  </span>
                  {canManage && one.state !== 'cancelled' && (
                    <Button variant="secondary" aria-label={t('agents_contractEditOne', { number: one.number })} onClick={() => setTyping(one)}>
                      {t('agents_contractEdit')}
                    </Button>
                  )}
                </li>
              ))}
            </ul>
          )}
          {canManage && (
            <Button icon={Plus} variant={contracts.length === 0 ? 'primary' : 'secondary'} onClick={() => setTyping('new')}>
              {t('agents_contractAdd')}
            </Button>
          )}
        </div>
      )}
    </Dialog>
  );
}

function ContractForm({ agent, contract, onClose, onDone }: { agent: { id: number; name: string }; contract: AgentContract | null; onClose: () => void; onDone: (message: string) => void }) {
  const t = useT();
  const save = useSaveContract(agent.id);
  const [form, setForm] = useState<{ kind: AgentContract['kind']; number: string; from: string; to: string }>({ kind: contract?.kind ?? 'gpx', number: contract?.number ?? '', from: contract?.starts_on ?? '', to: contract?.ends_on ?? '' });
  const [cancelling, setCancelling] = useState(false);
  const set = (change: Partial<typeof form>) => setForm((previous) => ({ ...previous, ...change }));
  const problem = (field: string) => fieldError(save.error, field);
  const ready = form.number.trim() !== '' && form.from !== '' && (form.to === '' || form.to >= form.from);
  const earned = contract?.earned_from ?? null;
  const send = (cancel: boolean) =>
    save.mutate(
      {
        id: contract?.id,
        input: cancel ? { kind: contract!.kind, number: contract!.number, starts_on: contract!.starts_on, ends_on: contract!.ends_on, cancel: true } : { kind: form.kind, number: form.number.trim(), starts_on: form.from, ends_on: form.to || null },
      },
      { onSuccess: ({ message }) => onDone(message) },
    );

  if (cancelling) {
    return (
      <Dialog
        open
        variant="center"
        role="alertdialog"
        title={t('agents_contractCancel')}
        description={t('agents_contractCancelText')}
        busy={save.isPending}
        hideClose
        onClose={() => setCancelling(false)}
        footer={
          <>
            <Button variant="secondary" disabled={save.isPending} onClick={() => setCancelling(false)}>
              {t('agents_contractKeep')}
            </Button>
            <Button variant="danger" loading={save.isPending} onClick={() => send(true)}>
              {t('agents_contractCancel')}
            </Button>
          </>
        }
      >
        <FormError message={save.error ? errorText(save.error, t) : null} />
      </Dialog>
    );
  }

  const submit = (event: FormEvent) => {
    event.preventDefault();
    if (!save.isPending && ready) send(false);
  };
  return (
    <Dialog open title={contract ? t('agents_contractEditOne', { number: contract.number }) : t('agents_contractAdd')} description={contract?.locked ? t('agents_contractLocked') : agent.name} busy={save.isPending} closeLabel={t('close')} onClose={onClose}>
      <form onSubmit={submit} className="flex flex-col gap-4">
        <Field label={t('agents_contractKind')} error={problem('kind')}>
          {(control) => (
            <select {...control} className={fieldClass} disabled={contract?.locked} value={form.kind} onChange={(event) => set({ kind: event.target.value as AgentContract['kind'] })}>
              <option value="gpx">{t('agents_contract_gpx')}</option>
              <option value="yatt">{t('agents_contract_yatt')}</option>
            </select>
          )}
        </Field>
        <Field label={t('agents_contractNo')} error={problem('number')}>
          {(control) => <input {...control} required maxLength={40} autoComplete="off" disabled={contract?.locked} className={fieldClass} value={form.number} onChange={(event) => set({ number: event.target.value })} />}
        </Field>
        <Field label={t('agents_contractFrom')} hint={earned ? t('agents_contractEarned', { day: dayMonth(earned) }) : undefined} error={problem('starts_on')}>
          {(control) => <input {...control} type="date" required max={earned ?? undefined} className={fieldClass} value={form.from} onChange={(event) => set({ from: event.target.value })} />}
        </Field>
        <Field label={t('agents_contractTo')} hint={t('agents_contractToHint')} error={problem('ends_on')}>
          {(control) => <input {...control} type="date" min={form.from || undefined} className={fieldClass} value={form.to} onChange={(event) => set({ to: event.target.value })} />}
        </Field>
        <FormError message={save.error && !['kind', 'number', 'starts_on', 'ends_on'].some(problem) ? errorText(save.error, t) : null} />
        <Button type="submit" loading={save.isPending} disabled={!ready}>
          {t('agents_contractSave')}
        </Button>
        {contract && !earned && !contract.locked && contract.state !== 'ended' && (
          <Button
            variant="ghost"
            disabled={save.isPending}
            onClick={() => {
              save.reset();
              setCancelling(true);
            }}
          >
            {t('agents_contractCancel')}
          </Button>
        )}
      </form>
    </Dialog>
  );
}
