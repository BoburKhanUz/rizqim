'use client';

import { useState } from 'react';
import { Button, Dialog, Field, FormError, cx, fieldClass } from '@rizqim/ui';
import type { Translate } from '@/i18n';
import { useAccess } from '../AuthProvider';
import { DEFAULT_TIMEZONE } from '../reports/period';
import { useI18n } from '../I18nProvider';
import { firstFieldError } from '../management/errors';
import { getApiErrorStatus } from '@rizqim/staff';
import { fromZonedInput, toZonedInput } from './marketingTime';
import { CAMPAIGN_CHANNELS, marketingReason, useCreateCampaign, useDeactivateCampaign, useUpdateCampaign, type Campaign, type CampaignChannel } from './marketingApi';

// What to tell about a refused change: the two limits (422 `campaign_limit`, `campaign_total_limit`) name their numbers,
// 403 is a role or a PIN session that may not change, a field message is the server's own
export function campaignErrorText(error: unknown, t: Translate, limits: { limit: number; totalLimit: number }): string {
  const reason = marketingReason(error);
  if (reason === 'campaign_limit') return t('mk_limitActive', { limit: limits.limit });
  if (reason === 'campaign_total_limit') return t('mk_limitTotal', { limit: limits.totalLimit });
  if (reason === 'invalid_schedule') return t('mk_invalidSchedule');
  const status = getApiErrorStatus(error);
  if (status === 403) return t('mk_writeForbidden');
  return firstFieldError(error) ?? t('mk_saveFailed');
}

interface Limits {
  limit: number;
  totalLimit: number;
}

// New campaign (no `campaign`) or edit one (name and end only: the code, channel and link never change)
export function CampaignDialog({ campaign, limits, onClose, onDone }: { campaign?: Campaign; limits: Limits; onClose: () => void; onDone: (message: string) => void }) {
  const { t } = useI18n();
  const editing = campaign !== undefined;
  // The store's wall clock (Asia/Tashkent when the access does not name a zone), not the browser's
  const zone = useAccess()?.timezone || DEFAULT_TIMEZONE;
  const [name, setName] = useState(campaign?.name ?? '');
  const [channel, setChannel] = useState<CampaignChannel>('store_qr');
  const [endsAt, setEndsAt] = useState(toZonedInput(campaign?.ends_at ?? null, zone));
  const [problem, setProblem] = useState<string | null>(null);
  const create = useCreateCampaign({ onSuccess: () => onDone(t('mk_created')) });
  const update = useUpdateCampaign({ onSuccess: () => onDone(t('mk_saved')) });
  const mutation = editing ? update : create;

  const submit = () => {
    const trimmed = name.trim();
    if (trimmed.length < 2 || trimmed.length > 120) {
      setProblem(t('mk_nameRequired'));
      return;
    }
    const ends = fromZonedInput(endsAt, zone);
    // A new campaign's end must be in the future; an edit may keep (or set) a past end: that ends the campaign
    if (!editing && ends && new Date(ends).getTime() <= Date.now()) {
      setProblem(t('mk_endsPast'));
      return;
    }
    setProblem(null);
    if (editing) {
      // Only what changed is sent
      const changes: { name?: string; ends_at?: string | null } = {};
      if (trimmed !== campaign.name) changes.name = trimmed;
      if (endsAt !== toZonedInput(campaign.ends_at, zone)) changes.ends_at = ends;
      if (Object.keys(changes).length === 0) {
        onClose();
        return;
      }
      update.mutate({ id: campaign.id, ...changes });
    } else create.mutate({ name: trimmed, channel, ends_at: ends });
  };

  return (
    <Dialog
      open
      variant="center"
      title={t(editing ? 'mk_editTitle' : 'mk_createTitle')}
      closeLabel={t('mk_close')}
      busy={mutation.isPending}
      onClose={onClose}
      footer={
        <>
          <Button variant="secondary" onClick={onClose} disabled={mutation.isPending}>
            {t('mk_cancel')}
          </Button>
          <Button loading={mutation.isPending} onClick={submit}>
            {t(editing ? 'mk_save' : 'mk_create')}
          </Button>
        </>
      }
    >
      <div className="flex flex-col gap-3">
        <Field label={t('mk_fieldName')} error={problem ?? undefined}>
          {(control) => (
            <input
              {...control}
              type="text"
              value={name}
              maxLength={120}
              data-autofocus
              onChange={(event) => {
                setName(event.target.value);
                setProblem(null);
              }}
              className={fieldClass}
            />
          )}
        </Field>
        {!editing && (
          <Field label={t('mk_fieldChannel')}>
            {(control) => (
              <select {...control} value={channel} onChange={(event) => setChannel(event.target.value as CampaignChannel)} className={cx(fieldClass)}>
                {CAMPAIGN_CHANNELS.map((key) => (
                  <option key={key} value={key}>
                    {t(`mk_channel_${key}`)}
                  </option>
                ))}
              </select>
            )}
          </Field>
        )}
        <Field label={t('mk_fieldEnds')} hint={t('mk_fieldEndsHint')}>
          {(control) => <input {...control} type="datetime-local" value={endsAt} onChange={(event) => setEndsAt(event.target.value)} className={cx(fieldClass, 'w-auto min-w-[min(100%,13rem)]')} />}
        </Field>
        {mutation.isError && <FormError message={campaignErrorText(mutation.error, t, limits)} />}
      </div>
    </Dialog>
  );
}

export function DeactivateDialog({ campaign, limits, onClose, onDone }: { campaign: Campaign; limits: Limits; onClose: () => void; onDone: (message: string) => void }) {
  const { t } = useI18n();
  const off = useDeactivateCampaign({ onSuccess: () => onDone(t('mk_deactivated')) });
  return (
    <Dialog
      open
      variant="center"
      title={t('mk_deactivateTitle')}
      description={t('mk_deactivateText', { name: campaign.name })}
      closeLabel={t('mk_close')}
      busy={off.isPending}
      onClose={onClose}
      footer={
        <>
          <Button variant="secondary" onClick={onClose} disabled={off.isPending}>
            {t('mk_cancel')}
          </Button>
          <Button variant="danger" loading={off.isPending} onClick={() => off.mutate(campaign.id)}>
            {t('mk_deactivate')}
          </Button>
        </>
      }
    >
      {off.isError && <FormError message={campaignErrorText(off.error, t, limits)} />}
    </Dialog>
  );
}
