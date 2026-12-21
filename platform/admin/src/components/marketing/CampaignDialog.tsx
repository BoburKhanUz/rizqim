'use client';

import { useState } from 'react';
import { Field, fieldClass } from '@rizqim/ui';
import { ApiError } from '@/lib/api/client';
import { CAMPAIGN_CHANNELS, useCreateCampaign, useUpdateCampaign, type Campaign, type CampaignChannel, type CampaignInput } from '@/lib/api/marketing';
import { errorText, fieldError } from '@/lib/errors';
import type { MessageKey } from '@/i18n';
import { useT } from '../I18nProvider';
import { CHANNEL_LABEL, fromLocalInput, toLocalInput } from './marketingModel';
import { LookupPicker, ReasonDialog } from './MarketingParts';

// A new campaign or the change of one (marketing.manage + a reason). The code is typed or left empty for the server to make;
// the code and the store of a campaign never change. The backend's own refusals (code_taken, code_reserved, invalid_schedule)
// are said at the field they belong to.

const CODE = /^[a-z0-9_]{3,32}$/;
const COST = /^\d{1,11}(\.\d{1,2})?$/;
const REFUSAL_FIELD: Record<string, { field: 'code' | 'ends'; text: MessageKey }> = {
  code_taken: { field: 'code', text: 'marketing_campaign_err_code_taken' },
  code_reserved: { field: 'code', text: 'marketing_campaign_err_code_reserved' },
  invalid_schedule: { field: 'ends', text: 'marketing_campaign_err_invalid_schedule' },
};

export function CampaignDialog({ campaign, onDone, onClose }: { campaign: Campaign | null; onDone: (message: string) => void; onClose: () => void }) {
  const t = useT();
  const create = useCreateCampaign();
  const update = useUpdateCampaign();
  const mutation = campaign ? update : create;

  const [name, setName] = useState(campaign?.name ?? '');
  const [code, setCode] = useState(campaign?.code ?? '');
  const [channel, setChannel] = useState<CampaignChannel>(campaign?.channel ?? 'instagram');
  const [store, setStore] = useState(campaign?.store ?? null);
  const [starts, setStarts] = useState(toLocalInput(campaign?.starts_at));
  const [ends, setEnds] = useState(toLocalInput(campaign?.ends_at));
  const [cost, setCost] = useState(campaign?.cost ? String(Number(campaign.cost)) : '');
  const [notes, setNotes] = useState(campaign?.notes ?? '');

  const refusal = mutation.error instanceof ApiError ? REFUSAL_FIELD[mutation.error.code] : undefined;
  const typed = code.trim().toLowerCase();
  const costText = cost.replace(/\s+/g, '').replace(',', '.');
  const startIso = fromLocalInput(starts);
  const endIso = fromLocalInput(ends);
  const nameBad = name.trim().length < 2 || name.trim().length > 120;
  const codeBad = !campaign && typed !== '' && !CODE.test(typed);
  const costBad = costText !== '' && !COST.test(costText);
  const scheduleBad = startIso !== null && endIso !== null && new Date(endIso).getTime() <= new Date(startIso).getTime();
  const valid = !nameBad && !codeBad && !costBad && !scheduleBad && (campaign === null || startIso !== null);

  const changes = (): Omit<CampaignInput, 'reason' | 'code' | 'store_id'> => {
    const next = { name: name.trim(), channel, starts_at: startIso, ends_at: endIso, cost: costText === '' ? null : costText, notes: notes.trim() === '' ? null : notes.trim() };
    if (!campaign) return { ...next, starts_at: startIso ?? undefined };
    const result: Omit<CampaignInput, 'reason' | 'code' | 'store_id'> = {};
    if (next.name !== campaign.name) result.name = next.name;
    if (next.channel !== campaign.channel) result.channel = next.channel;
    if (next.starts_at !== null && next.starts_at !== fromLocalInput(toLocalInput(campaign.starts_at))) result.starts_at = next.starts_at;
    if (next.ends_at !== (campaign.ends_at ? fromLocalInput(toLocalInput(campaign.ends_at)) : null)) result.ends_at = next.ends_at;
    if ((next.cost === null ? null : Number(next.cost)) !== (campaign.cost === null ? null : Number(campaign.cost))) result.cost = next.cost;
    if (next.notes !== (campaign.notes ?? null)) result.notes = next.notes;
    return result;
  };
  const changed = campaign === null || Object.keys(changes()).length > 0;

  const submit = (reason: string) => {
    const body = changes();
    if (campaign) update.mutate({ id: campaign.id, ...body, reason }, { onSuccess: () => onDone(t('marketing_campaign_saved')) });
    else {
      const input: CampaignInput & { name: string; channel: CampaignChannel } = { ...body, name: name.trim(), channel, reason };
      if (typed !== '') input.code = typed;
      if (store) input.store_id = store.id;
      if (body.ends_at === null) delete input.ends_at;
      if (body.cost === null) delete input.cost;
      if (body.notes === null) delete input.notes;
      create.mutate(input, { onSuccess: () => onDone(t('marketing_campaign_created')) });
    }
  };

  const err = (field: string) => fieldError(mutation.error, field);

  return (
    <ReasonDialog
      title={campaign ? t('marketing_campaign_editTitle', { name: campaign.name }) : t('marketing_campaign_newTitle')}
      text={t('marketing_campaign_dialogText')}
      submitLabel={t('save')}
      busy={mutation.isPending}
      error={mutation.error && !refusal ? errorText(mutation.error, t) : null}
      reasonError={err('reason')}
      canSubmit={valid && changed}
      onClose={onClose}
      onSubmit={submit}
    >
      <Field label={t('marketing_campaign_name')} error={name !== '' && nameBad ? t('marketing_campaign_nameBad') : err('name')}>
        {(control) => <input {...control} data-autofocus type="text" className={fieldClass} value={name} maxLength={120} onChange={(event) => setName(event.target.value)} />}
      </Field>
      <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
        <Field label={t('marketing_campaign_channel')} error={err('channel')}>
          {(control) => (
            <select {...control} className={fieldClass} value={channel} onChange={(event) => setChannel(event.target.value as CampaignChannel)}>
              {CAMPAIGN_CHANNELS.map((option) => (
                <option key={option} value={option}>
                  {t(CHANNEL_LABEL[option])}
                </option>
              ))}
            </select>
          )}
        </Field>
        <Field
          label={t('marketing_campaign_code')}
          hint={campaign ? t('marketing_campaign_codeLocked') : t('marketing_campaign_codeHint')}
          error={codeBad ? t('marketing_campaign_codeBad') : refusal?.field === 'code' ? t(refusal.text) : err('code')}
        >
          {(control) => <input {...control} type="text" className={`${fieldClass} font-mono`} value={code} maxLength={32} disabled={campaign !== null} onChange={(event) => setCode(event.target.value)} />}
        </Field>
      </div>
      <LookupPicker label={t('marketing_campaign_store')} kind="store" value={store} onChange={setStore} disabled={campaign !== null} hint={t('marketing_campaign_storeHint')} />
      <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
        <Field label={t('marketing_campaign_starts')} hint={campaign ? undefined : t('marketing_campaign_startsHint')} error={err('starts_at')}>
          {(control) => <input {...control} type="datetime-local" className={fieldClass} value={starts} onChange={(event) => setStarts(event.target.value)} />}
        </Field>
        <Field
          label={t('marketing_campaign_ends')}
          hint={t('marketing_campaign_endsHint')}
          error={scheduleBad ? t('marketing_campaign_scheduleBad') : refusal?.field === 'ends' ? t(refusal.text) : err('ends_at')}
        >
          {(control) => <input {...control} type="datetime-local" className={fieldClass} value={ends} onChange={(event) => setEnds(event.target.value)} />}
        </Field>
      </div>
      <Field label={t('marketing_campaign_cost')} error={costBad ? t('marketing_campaign_costBad') : err('cost')}>
        {(control) => <input {...control} type="text" inputMode="decimal" className={fieldClass} value={cost} onChange={(event) => setCost(event.target.value)} />}
      </Field>
      <Field label={t('marketing_campaign_notes')} error={err('notes')}>
        {(control) => <textarea {...control} rows={2} maxLength={2000} className={fieldClass} value={notes} onChange={(event) => setNotes(event.target.value)} />}
      </Field>
    </ReasonDialog>
  );
}
