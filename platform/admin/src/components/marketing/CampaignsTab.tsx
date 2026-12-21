'use client';

import { useEffect, useState } from 'react';
import { BarChart3, Copy, Download, Info, Megaphone, Pencil, Plus, Search } from 'lucide-react';
import { Button, Card, Dialog, Field, fieldClass, IconButton, Notice, Pill, Switch } from '@rizqim/ui';
import { saveFile } from '@/lib/api/client';
import {
  CAMPAIGN_CHANNELS,
  CAMPAIGN_STATUS_FILTERS,
  DEFAULT_CAMPAIGN_FILTERS,
  downloadCampaignQr,
  useCampaign,
  useCampaigns,
  useSetCampaignActive,
  QR_TARGETS,
  type Campaign,
  type CampaignChannel,
  type CampaignFilters,
  type QrFormat,
  type QrTarget,
} from '@/lib/api/marketing';
import { copyText } from '@/lib/clipboard';
import { errorText, fieldError } from '@/lib/errors';
import { when } from '@/lib/format';
import { useCan } from '../AuthProvider';
import { useT } from '../I18nProvider';
import { CampaignDialog } from './CampaignDialog';
import { CampaignReportDialog, CampaignReportPanel } from './CampaignReport';
import { CAMPAIGN_LABEL, CAMPAIGN_TONE, CHANNEL_LABEL, money } from './marketingModel';
import { Chip, ChipRow, ListState, Pager, ReasonDialog } from './MarketingParts';

// Kampaniyalar (T3 step 4): the links (bot, Mini App, landing) and QR codes that tell where a customer came from, and how many
// signed up through each. Reading needs marketing.view; adding, changing and switching on or off marketing.manage with a
// reason. A campaign is never deleted, only switched off. While attribution is not switched on (`collecting` false) links and
// QR work but nothing is counted, and the tab says so.

const STATUS_LABEL = { all: 'marketing_all', active: 'marketing_campaign_active', inactive: 'marketing_campaign_inactive' } as const;

export function CampaignsTab() {
  const t = useT();
  const { can } = useCan();
  const manage = can('marketing.manage');
  const [filters, setFilters] = useState<CampaignFilters>(DEFAULT_CAMPAIGN_FILTERS);
  const [search, setSearch] = useState('');
  useEffect(() => {
    const timer = setTimeout(() => setFilters((previous) => (previous.q === search.trim() ? previous : { ...previous, q: search.trim(), page: 1 })), 300);
    return () => clearTimeout(timer);
  }, [search]);
  const campaigns = useCampaigns(filters);
  const [editing, setEditing] = useState<Campaign | 'new' | null>(null);
  const [opened, setOpened] = useState<number | null>(null);
  const [reporting, setReporting] = useState<number | null>(null);
  const [showReport, setShowReport] = useState(false);
  const [toggling, setToggling] = useState<Campaign | null>(null);
  const [notice, setNotice] = useState<string | null>(null);

  const page = campaigns.data;
  const filtered = Boolean(filters.q || filters.channel || filters.status !== 'all');
  const done = (message: string) => {
    setEditing(null);
    setToggling(null);
    setNotice(message);
  };

  return (
    <div className="flex max-w-5xl flex-col gap-3">
      <Notice message={notice} />
      {page && !page.collecting && (
        <p role="status" className="flex items-start gap-2 rounded-control bg-warning-soft px-3 py-2.5 text-footnote font-bold text-warning-soft-fg">
          <Info aria-hidden="true" className="mt-0.5 size-4 shrink-0" />
          {t('marketing_campaign_notCollecting')}
        </p>
      )}
      <div className="flex flex-wrap items-end justify-between gap-2">
        <Field label={t('marketing_campaign_search')} className="w-full sm:w-72">
          {(control) => (
            <div className="relative">
              <Search aria-hidden="true" className="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-fg-muted" />
              <input {...control} type="search" maxLength={50} className={`${fieldClass} pl-9`} value={search} placeholder={t('marketing_campaign_searchHint')} onChange={(event) => setSearch(event.target.value)} />
            </div>
          )}
        </Field>
        <div className="flex flex-wrap gap-2">
          <Button variant="secondary" icon={BarChart3} aria-pressed={showReport} onClick={() => setShowReport((value) => !value)}>
            {showReport ? t('marketing_rep_hide') : t('marketing_rep_show')}
          </Button>
          {manage && (
            <Button icon={Plus} onClick={() => setEditing('new')}>
              {t('marketing_campaign_new')}
            </Button>
          )}
        </div>
      </div>
      {showReport && <CampaignReportPanel onOpen={setReporting} />}
      <ChipRow label={t('marketing_campaign_statusFilter')}>
        <Chip on={filters.status === 'all'} onClick={() => setFilters({ ...filters, status: 'all', page: 1 })}>
          {t('marketing_all')}
        </Chip>
        {CAMPAIGN_STATUS_FILTERS.map((value) => (
          <Chip key={value} on={filters.status === value} onClick={() => setFilters({ ...filters, status: value, page: 1 })}>
            {t(STATUS_LABEL[value])}
          </Chip>
        ))}
      </ChipRow>
      <Field label={t('marketing_campaign_channelFilter')} className="w-full sm:w-64">
        {(control) => (
          <select {...control} className={fieldClass} value={filters.channel} onChange={(event) => setFilters({ ...filters, channel: event.target.value as CampaignChannel | '', page: 1 })}>
            <option value="">{t('marketing_all')}</option>
            {CAMPAIGN_CHANNELS.map((value) => (
              <option key={value} value={value}>
                {t(CHANNEL_LABEL[value])}
              </option>
            ))}
          </select>
        )}
      </Field>

      <ListState
        loading={campaigns.isPending}
        error={campaigns.error}
        fetching={campaigns.isFetching}
        onRetry={() => void campaigns.refetch()}
        empty={(page?.data.length ?? 0) === 0}
        emptyTitle={filtered ? t('marketing_campaign_emptyFiltered') : t('marketing_campaign_empty')}
        emptyText={filtered ? undefined : t('marketing_campaign_emptyText')}
        icon={Megaphone}
        errorTitle={t('marketing_loadError')}
      >
        <p className="px-1 text-caption text-fg-muted">{t('marketing_total', { count: page?.total ?? 0 })}</p>
        <ul aria-label={t('marketing_campaign_list')} className="flex flex-col gap-3">
          {page?.data.map((campaign) => (
            <li key={campaign.id}>
              <Card className="flex flex-col gap-2">
                <div className="flex flex-wrap items-start justify-between gap-2">
                  <div className="flex min-w-0 flex-col gap-1">
                    <div className="flex flex-wrap items-center gap-2">
                      <h3 className="break-words text-headline font-bold text-fg">{campaign.name}</h3>
                      <Pill tone={CAMPAIGN_TONE[campaign.status]}>{t(CAMPAIGN_LABEL[campaign.status])}</Pill>
                    </div>
                    <p className="text-footnote text-fg-muted">
                      {[
                        <span key="code" className="font-mono">{campaign.code}</span>,
                        t(CHANNEL_LABEL[campaign.channel]),
                        campaign.store ? t('marketing_campaign_ofStore', { name: campaign.store.name }) : t('marketing_campaign_ownStore'),
                      ].flatMap((part, index) => (index === 0 ? [part] : [' · ', part]))}
                    </p>
                    <p className="text-footnote text-fg-muted">
                      {t('marketing_campaign_period', { from: when(campaign.starts_at), to: campaign.ends_at ? when(campaign.ends_at) : t('marketing_campaign_noEnd') })}
                      {campaign.cost !== null && ` · ${money(campaign.cost)}`}
                    </p>
                  </div>
                  <div className="flex flex-wrap items-center gap-1">
                    <Button variant="secondary" onClick={() => setOpened(campaign.id)} aria-label={t('marketing_campaign_open', { name: campaign.name })}>
                      {t('marketing_campaign_details')}
                    </Button>
                    <Button variant="secondary" onClick={() => setReporting(campaign.id)} aria-label={t('marketing_rep_openCampaign', { name: campaign.name })}>
                      {t('marketing_rep_button')}
                    </Button>
                    {manage && (
                      <>
                        <Switch checked={campaign.is_active} onChange={() => setToggling(campaign)} label={campaign.is_active ? t('marketing_campaign_turnOff', { name: campaign.name }) : t('marketing_campaign_turnOn', { name: campaign.name })} />
                        <IconButton icon={Pencil} label={t('marketing_campaign_edit', { name: campaign.name })} onClick={() => setEditing(campaign)} />
                      </>
                    )}
                  </div>
                </div>
                <dl className="flex gap-6">
                  <Stat label={t('marketing_campaign_signups')} value={String(campaign.signups)} />
                </dl>
              </Card>
            </li>
          ))}
        </ul>
        {page && <Pager page={page.current_page} lastPage={page.last_page} onPage={(next) => setFilters({ ...filters, page: next })} />}
      </ListState>

      {editing && <CampaignDialog campaign={editing === 'new' ? null : editing} onClose={() => setEditing(null)} onDone={done} />}
      {reporting !== null && <CampaignReportDialog id={reporting} onClose={() => setReporting(null)} />}
      {opened !== null && <CampaignCardDialog id={opened} onClose={() => setOpened(null)} />}
      {toggling && <ToggleDialog campaign={toggling} onClose={() => setToggling(null)} onDone={done} />}
    </div>
  );
}

function Stat({ label, value }: { label: string; value: string }) {
  return (
    <div className="flex flex-col">
      <dt className="text-caption font-bold text-fg-muted">{label}</dt>
      <dd className="text-body font-bold text-fg">{value}</dd>
    </div>
  );
}

const TARGET_LABEL = { bot: 'marketing_link_bot', miniapp: 'marketing_link_miniapp', landing: 'marketing_link_landing' } as const;

// The card of a campaign: the counts, its links (copy) and their QR codes (PNG for screens, SVG for print), saved as files
function CampaignCardDialog({ id, onClose }: { id: number; onClose: () => void }) {
  const t = useT();
  const card = useCampaign(id);
  const campaign = card.data;
  const [message, setMessage] = useState<{ tone: 'ok' | 'error'; text: string } | null>(null);
  const [busy, setBusy] = useState<string | null>(null);

  const copy = async (url: string) => {
    const copied = await copyText(url);
    setMessage(copied ? { tone: 'ok', text: t('marketing_link_copied') } : { tone: 'error', text: t('marketing_link_copyFailed') });
  };
  const save = async (target: QrTarget, format: QrFormat) => {
    if (!campaign) return;
    setBusy(`${target}.${format}`);
    setMessage(null);
    try {
      saveFile(await downloadCampaignQr(campaign.id, campaign.code, target, format));
      setMessage({ tone: 'ok', text: t('marketing_qr_done') });
    } catch (error) {
      setMessage({ tone: 'error', text: errorText(error, t) });
    } finally {
      setBusy(null);
    }
  };

  return (
    <Dialog open title={campaign ? t('marketing_campaign_cardTitle', { name: campaign.name }) : t('marketing_campaign_cardLoading')} closeLabel={t('close')} onClose={onClose}>
      {card.error ? (
        <p role="alert" className="text-footnote font-bold text-danger-soft-fg">
          {errorText(card.error, t)}
        </p>
      ) : !campaign ? (
        <p className="text-footnote text-fg-muted">{t('loading')}</p>
      ) : (
        <div className="flex flex-col gap-4">
          {!campaign.collecting && (
            <p role="status" className="rounded-control bg-warning-soft px-3 py-2.5 text-footnote font-bold text-warning-soft-fg">
              {t('marketing_campaign_notCollecting')}
            </p>
          )}
          <dl className="grid grid-cols-1 gap-x-6 gap-y-2 sm:grid-cols-3">
            <Stat label={t('marketing_campaign_signups')} value={String(campaign.counts.signups)} />
            <Stat label={t('marketing_campaign_withPhone')} value={String(campaign.counts.with_phone)} />
            <Stat label={t('marketing_campaign_pending')} value={String(campaign.counts.pending)} />
          </dl>
          {campaign.notes && <p className="whitespace-pre-line text-footnote text-fg-muted">{campaign.notes}</p>}
          <section aria-label={t('marketing_campaign_links')} className="flex flex-col gap-3">
            <p className="text-footnote text-fg-muted">{t('marketing_campaign_linksHint')}</p>
            {QR_TARGETS.map((target) => {
              const url = campaign.links[target];
              const name = t(TARGET_LABEL[target]);
              return (
                <div key={target} className="flex flex-col gap-2 rounded-card border border-line p-3">
                  <p className="text-caption font-bold text-fg-muted">{name}</p>
                  {url ? (
                    <>
                      <p className="break-all font-mono text-footnote text-fg">{url}</p>
                      <div className="flex flex-wrap gap-2">
                        <Button variant="secondary" icon={Copy} onClick={() => void copy(url)} aria-label={t('marketing_link_copy', { name })}>
                          {t('copy')}
                        </Button>
                        {(['png', 'svg'] as const).map((format) => (
                          <Button key={format} variant="secondary" icon={Download} loading={busy === `${target}.${format}`} disabled={busy !== null} onClick={() => void save(target, format)} aria-label={t(format === 'png' ? 'marketing_qr_png' : 'marketing_qr_svg', { name })}>
                            {format.toUpperCase()}
                          </Button>
                        ))}
                      </div>
                    </>
                  ) : (
                    <p className="text-footnote text-fg-muted">{t('marketing_link_unavailable')}</p>
                  )}
                </div>
              );
            })}
          </section>
          {message && (
            <p role={message.tone === 'error' ? 'alert' : 'status'} className={`text-footnote font-bold ${message.tone === 'error' ? 'text-danger-soft-fg' : 'text-success-soft-fg'}`}>
              {message.text}
            </p>
          )}
        </div>
      )}
    </Dialog>
  );
}

function ToggleDialog({ campaign, onDone, onClose }: { campaign: Campaign; onDone: (message: string) => void; onClose: () => void }) {
  const t = useT();
  const toggle = useSetCampaignActive();
  const turnOn = !campaign.is_active;
  return (
    <ReasonDialog
      title={turnOn ? t('marketing_campaign_onTitle') : t('marketing_campaign_offTitle')}
      text={turnOn ? t('marketing_campaign_onText', { name: campaign.name }) : t('marketing_campaign_offText', { name: campaign.name })}
      submitLabel={turnOn ? t('marketing_turnOn') : t('marketing_turnOff')}
      busy={toggle.isPending}
      error={toggle.error ? errorText(toggle.error, t) : null}
      reasonError={fieldError(toggle.error, 'reason')}
      onClose={onClose}
      onSubmit={(reason) => toggle.mutate({ id: campaign.id, active: turnOn, reason }, { onSuccess: () => onDone(turnOn ? t('marketing_campaign_turnedOn') : t('marketing_campaign_turnedOff')) })}
    />
  );
}
