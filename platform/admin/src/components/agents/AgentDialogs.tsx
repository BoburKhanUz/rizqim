'use client';

import { useState, type FormEvent } from 'react';
import { Button, Dialog, Field, fieldClass, FormError } from '@rizqim/ui';
import { keyAfter, useAgents, useGiveApplication, useInviteAgent, useMovePlaces, type AgentInvited, type AgentList } from '@/lib/api/agents';
import { idempotencyKey } from '@/lib/api/orders';
import { errorText, fieldError } from '@/lib/errors';
import { useT } from '../I18nProvider';

// A new agent: name, phone, where they work. The answer is a one-time link (InviteLinkDialog)
export function InviteAgentDialog({ areas, onClose, onDone }: { areas: AgentList['areas']; onClose: () => void; onDone: (invited: AgentInvited) => void }) {
  const t = useT();
  const invite = useInviteAgent();
  const [form, setForm] = useState({ name: '', phone: '+998', region: areas.length === 1 ? String(areas[0]!.id) : '', district: '' });
  const set = (change: Partial<typeof form>) => setForm((previous) => ({ ...previous, ...change }));
  const districts = areas.find((area) => String(area.id) === form.region)?.districts ?? [];
  const problem = (field: string) => fieldError(invite.error, field);
  const placed = ['name', 'phone', 'region_id', 'district_id'].some(problem);
  const ready = form.name.trim().length >= 2 && form.phone.replace(/\D/g, '').length >= 9 && form.region !== '';

  const submit = (event: FormEvent) => {
    event.preventDefault();
    if (invite.isPending || !ready) return;
    invite.mutate({ name: form.name.trim(), phone: form.phone.trim(), region_id: Number(form.region), district_id: form.district ? Number(form.district) : null }, { onSuccess: ({ data }) => onDone(data) });
  };

  return (
    <Dialog open title={t('agents_invite')} description={t('agents_inviteText')} busy={invite.isPending} closeLabel={t('close')} onClose={onClose}>
      <form onSubmit={submit} className="flex flex-col gap-4">
        <Field label={t('agents_name')} error={problem('name')}>
          {(control) => <input {...control} data-autofocus required maxLength={100} autoComplete="off" className={fieldClass} value={form.name} onChange={(event) => set({ name: event.target.value })} />}
        </Field>
        <Field label={t('agents_phone')} error={problem('phone')}>
          {(control) => <input {...control} required type="tel" maxLength={20} autoComplete="off" className={fieldClass} value={form.phone} onChange={(event) => set({ phone: event.target.value })} />}
        </Field>
        <Field label={t('agents_region')} error={problem('region_id')}>
          {(control) => (
            <select {...control} required className={fieldClass} value={form.region} onChange={(event) => set({ region: event.target.value, district: '' })}>
              <option value="">{t('agents_choose')}</option>
              {areas.map((area) => (
                <option key={area.id} value={area.id}>
                  {area.name}
                </option>
              ))}
            </select>
          )}
        </Field>
        {districts.length > 0 && (
          <Field label={t('agents_district')} error={problem('district_id')}>
            {(control) => (
              <select {...control} className={fieldClass} value={form.district} onChange={(event) => set({ district: event.target.value })}>
                <option value="">{t('agents_wholeRegion')}</option>
                {districts.map((district) => (
                  <option key={district.id} value={district.id}>
                    {district.name}
                  </option>
                ))}
              </select>
            )}
          </Field>
        )}
        <FormError message={invite.error && !placed ? errorText(invite.error, t) : null} />
        <Button type="submit" loading={invite.isPending} disabled={!ready}>
          {t('agents_inviteSend')}
        </Button>
      </form>
    </Dialog>
  );
}

// One of the agents who can take work now (signed in to the app, not blocked)
function ChooseAgentDialog({ title, text, label, submitLabel, except, busy, error, onChoose, onClose }: { title: string; text: string; label: string; submitLabel: string; except?: number; busy: boolean; error: unknown; onChoose: (agentId: number) => void; onClose: () => void }) {
  const t = useT();
  const agents = useAgents();
  const [chosen, setChosen] = useState('');
  const open = agents.data?.agents.filter((agent) => agent.state === 'active' && agent.id !== except) ?? [];
  const failed = error ?? (agents.data ? null : agents.error);
  return (
    <Dialog open title={title} description={text} busy={busy} closeLabel={t('close')} onClose={onClose}>
      <form
        className="flex flex-col gap-4"
        onSubmit={(event) => {
          event.preventDefault();
          if (!busy && chosen) onChoose(Number(chosen));
        }}
      >
        {agents.data && open.length === 0 ? (
          <p className="text-body text-fg">{t('agents_noOther')}</p>
        ) : (
          <Field label={label}>
            {(control) => (
              <select {...control} required className={fieldClass} value={chosen} disabled={!agents.data} onChange={(event) => setChosen(event.target.value)}>
                <option value="">{t(agents.data || agents.isError ? 'agents_choose' : 'loading')}</option>
                {open.map((agent) => (
                  <option key={agent.id} value={agent.id}>
                    {`${agent.name}, ${agent.area}`}
                  </option>
                ))}
              </select>
            )}
          </Field>
        )}
        <FormError message={failed ? errorText(failed, t) : null} />
        <Button type="submit" loading={busy} disabled={chosen === ''}>
          {submitLabel}
        </Button>
      </form>
    </Dialog>
  );
}

// Every place of `agent`, or `place` alone, goes to another agent; `open`: how many of them work already, and earn for who holds them
export function MovePlacesDialog({ agent, place, count = 0, open = 0, onClose, onDone }: { agent: { id: number; name: string }; place?: { uuid: string; name: string }; count?: number; open?: number; onClose: () => void; onDone: (message: string) => void }) {
  const t = useT();
  const move = useMovePlaces();
  const [key, setKey] = useState(idempotencyKey);
  // One choice, one key: another agent chosen after a lost answer is another request
  const [asked, setAsked] = useState<number | null>(null);
  return (
    <ChooseAgentDialog
      title={place ? t('agents_moveOne') : `${t('agents_move')}: ${agent.name}`}
      text={place ? t('agents_moveOneText', { name: place.name }) : [t('agents_moveAllText', { count }), open > 0 && t('agents_moveOpenText', { count: open })].filter(Boolean).join(' ')}
      label={t('agents_moveTo')}
      submitLabel={t('agents_moveConfirm')}
      except={agent.id}
      busy={move.isPending}
      error={move.error}
      onClose={onClose}
      onChoose={(to) => {
        const mine = asked === null || asked === to ? key : idempotencyKey();
        setAsked(to);
        setKey(mine);
        move.mutate({ id: agent.id, to, place: place?.uuid, key: mine }, { onSuccess: ({ message }) => onDone(message), onError: (error) => setKey(keyAfter(mine, error)) });
      }}
    />
  );
}

export function GiveApplicationDialog({ uuid, onClose, onDone }: { uuid: string; onClose: () => void; onDone: () => void }) {
  const t = useT();
  const give = useGiveApplication(uuid);
  return (
    <ChooseAgentDialog
      title={t('agents_give')}
      text={t('agents_giveText')}
      label={t('agents_giveTo')}
      submitLabel={t('agents_give')}
      busy={give.isPending}
      error={give.error}
      onClose={onClose}
      onChoose={(agentId) => give.mutate(agentId, { onSuccess: onDone })}
    />
  );
}
