'use client';

import { useEffect, useState } from 'react';
import { ChartColumn, Copy, Download, Pencil, Plus, Printer, PowerOff, QrCode } from 'lucide-react';
import { Button, Card, EmptyState, FormError, InlineError, Notice, Skeleton, formatMoney, formatNumber } from '@rizqim/ui';
import { getApiErrorStatus, StaffApiError } from '@rizqim/staff';
import type { Translate } from '@/i18n';
import { useAccess } from '../AuthProvider';
import { useI18n } from '../I18nProvider';
import { saveBlob } from '../reports/download';
import { DEFAULT_TIMEZONE } from '../reports/period';
import { PRINT_CSS } from '../reports/printCss';
import { DataTable, Pill, Td, Th, type Tone } from '../reports/ui';
import { CampaignDialog, DeactivateDialog } from './CampaignDialogs';
import { CampaignReportPanel } from './CampaignReportPanel';
import { formatMoment } from './marketingTime';
import { useCampaigns, useDownloadQr, useQrPreview, useStoreLink, type Campaign, type MarketingCounts, type QrFormat } from './marketingApi';

// The only 403 that means "this is for the whole restaurant" (a branch-bound member)
const STORE_WIDE = 'store_wide_report';

const STATUS_TONE: Record<string, Tone> = { active: 'success', scheduled: 'info', ended: 'neutral', inactive: 'neutral' };

export function StoreWideNote() {
  const { t } = useI18n();
  return (
    <Card>
      <p role="status" className="text-body text-fg">
        {t('mk_storeWide')}
      </p>
    </Card>
  );
}

function readProblem(error: unknown, t: Translate): string | null {
  if (getApiErrorStatus(error) !== 403) return null;
  return error instanceof StaffApiError && error.reason === STORE_WIDE ? t('mk_storeWide') : t('mk_forbidden');
}

// "Marketing": the restaurant's customer link with its QR code and the restaurant's own campaigns. Reading needs
// reports.view, changing settings.manage (and never a staff PIN session): write controls hide without it, the server decides.
export function StoreLinkView() {
  const { t } = useI18n();
  const access = useAccess();
  // A restaurant-wide section: a branch-bound member is told so and nothing is asked (the server would answer 403 store_wide_report)
  const branchBound = access?.branchScoped === true;
  const canManage = access === null || access.permissions.includes('settings.manage');
  const link = useStoreLink(!branchBound);
  const campaigns = useCampaigns(!branchBound);
  const [notice, setNotice] = useState<string | null>(null);
  const [editing, setEditing] = useState<Campaign | 'new' | null>(null);
  const [deactivating, setDeactivating] = useState<Campaign | null>(null);
  const [reportId, setReportId] = useState<number | null>(null);

  if (branchBound) return <StoreWideNote />;

  const refused = readProblem(link.error, t) ?? readProblem(campaigns.error, t);
  if (refused) {
    return (
      <Card>
        <p role="alert" className="text-body text-fg">
          {refused}
        </p>
      </Card>
    );
  }
  const failed = link.isError || campaigns.isError;
  const retry = () => {
    void link.refetch();
    void campaigns.refetch();
  };
  // Nothing to show yet: the error takes the place. With data, a failed background refetch must not unmount what is open
  if (failed && (!link.data || !campaigns.data)) {
    return <InlineError title={t('mk_loadError')} message={t('loadErrorText')} retryLabel={t('retry')} retrying={link.isFetching || campaigns.isFetching} onRetry={retry} />;
  }
  if (!link.data || !campaigns.data) {
    return (
      <div className="flex flex-col gap-4" role="status" aria-busy="true">
        <Skeleton className="h-24 w-full" />
        <Skeleton className="h-64 w-full" />
      </div>
    );
  }

  const list = campaigns.data;
  const limits = { limit: list.limit, totalLimit: list.total_limit };
  const reportCampaign = list.data.find((row) => row.id === reportId) ?? null;
  const activeCount = list.data.filter((row) => row.status === 'active').length;
  const collecting = link.data.collecting && list.collecting;
  const done = (message: string) => {
    setEditing(null);
    setDeactivating(null);
    setNotice(message);
  };

  return (
    <div className="flex flex-col gap-6">
      <style>{PRINT_CSS}</style>
      <p className="text-body text-fg-muted print:hidden">{t('mk_intro')}</p>
      {failed && (
        <div role="alert" className="flex flex-wrap items-center justify-between gap-3 rounded-control bg-danger-soft px-3 py-2.5 text-footnote font-bold text-danger-soft-fg print:hidden">
          <span>
            {t('mk_loadError')}. {t('loadErrorText')}
          </span>
          <Button variant="secondary" loading={link.isFetching || campaigns.isFetching} onClick={retry}>
            {t('retry')}
          </Button>
        </div>
      )}
      <div className="print:hidden">
        <Notice message={notice} />
      </div>
      {!collecting && (
        <p role="status" data-testid="not-collecting" className="rounded-control bg-warning-soft px-3 py-2.5 text-footnote font-bold text-warning-soft-fg print:hidden">
          {t('mk_notCollecting')}
        </p>
      )}

      <LinkCard miniapp={link.data.links.miniapp} bot={link.data.links.bot} counts={link.data.counts} totals={link.data.totals} onNotice={setNotice} />

      <section aria-labelledby="mk-campaigns" className="flex flex-col gap-3 print:hidden">
        <div className="flex flex-wrap items-center justify-between gap-3">
          <div>
            <h2 id="mk-campaigns" className="text-headline font-bold text-fg">
              {t('mk_campaignsTitle')}
            </h2>
            <p className="text-footnote text-fg-muted">{t('mk_campaignsHint', { active: activeCount, limit: list.limit, total: list.data.length, totalLimit: list.total_limit })}</p>
          </div>
          {canManage && (
            <Button icon={Plus} onClick={() => setEditing('new')}>
              {t('mk_new')}
            </Button>
          )}
        </div>
        {list.data.length === 0 ? (
          <EmptyState icon={QrCode} title={t('mk_campaignsTitle')} text={t('mk_campaignsNone')} />
        ) : (
          <CampaignTable rows={list.data} canManage={canManage} onEdit={setEditing} onDeactivate={setDeactivating} onReport={(row) => setReportId(row.id)} onNotice={setNotice} />
        )}
        {reportCampaign && <CampaignReportPanel key={reportCampaign.id} campaign={reportCampaign} onClose={() => setReportId(null)} />}
      </section>

      {editing && <CampaignDialog campaign={editing === 'new' ? undefined : editing} limits={limits} onClose={() => setEditing(null)} onDone={done} />}
      {deactivating && <DeactivateDialog campaign={deactivating} limits={limits} onClose={() => setDeactivating(null)} onDone={done} />}
    </div>
  );
}

function Counts({ title, counts }: { title: string; counts: MarketingCounts }) {
  const { t, language } = useI18n();
  const cells: [string, string][] = [
    [t('mk_signups'), formatNumber(counts.signups, language)],
    [t('mk_customersOrdered'), formatNumber(counts.customers_ordered, language)],
    [t('mk_orders'), formatNumber(counts.orders, language)],
    [t('mk_revenue'), formatMoney(counts.revenue, language)],
  ];
  return (
    <div className="flex flex-col gap-2">
      <h3 className="text-footnote font-bold text-fg-muted">{title}</h3>
      <dl className="grid grid-cols-2 gap-3 sm:grid-cols-4">
        {cells.map(([label, value]) => (
          <div key={label} className="rounded-control bg-surface-2 p-3">
            <dt className="text-caption text-fg-muted">{label}</dt>
            <dd className="text-body font-bold tabular-nums text-fg">{value}</dd>
          </div>
        ))}
      </dl>
    </div>
  );
}

function LinkCard({ miniapp, bot, counts, totals, onNotice }: { miniapp: string | null; bot: string | null; counts: MarketingCounts; totals: MarketingCounts; onNotice: (message: string | null) => void }) {
  const { t } = useI18n();
  return (
    <Card className="flex flex-col gap-5" aria-labelledby="mk-link">
      <h2 id="mk-link" className="text-headline font-bold text-fg print:hidden">
        {t('mk_linkTitle')}
      </h2>
      {miniapp === null && bot === null ? (
        <p className="text-body text-fg-muted">{t('mk_linkNone')}</p>
      ) : (
        <div className="flex flex-col gap-3 print:hidden">
          {miniapp && <LinkRow label={t('mk_linkMiniapp')} url={miniapp} onNotice={onNotice} />}
          {bot && <LinkRow label={t('mk_linkBot')} url={bot} onNotice={onNotice} />}
        </div>
      )}
      <div className="flex flex-col gap-4 print:hidden">
        <Counts title={t('mk_totalsTitle')} counts={totals} />
        <Counts title={t('mk_bareTitle')} counts={counts} />
        <p className="text-caption text-fg-muted">{t('mk_countsNote')}</p>
      </div>
      {miniapp !== null && <QrBlock campaignId={null} caption={miniapp} onNotice={onNotice} heading={t('mk_qrTitle')} />}
    </Card>
  );
}

function LinkRow({ label, url, onNotice }: { label: string; url: string; onNotice: (message: string | null) => void }) {
  const { t } = useI18n();
  const copy = async () => {
    try {
      await navigator.clipboard.writeText(url);
      onNotice(t('mk_copied'));
    } catch {
      onNotice(t('mk_copyFailed'));
    }
  };
  return (
    <div className="flex flex-wrap items-center gap-2">
      <span className="w-full text-footnote sm:w-40 sm:shrink-0 text-fg-muted">{label}</span>
      <input readOnly value={url} aria-label={label} onFocus={(event) => event.currentTarget.select()} className="min-w-0 flex-1 rounded-control border border-line bg-surface px-3 py-2 text-body text-fg" />
      <Button variant="secondary" icon={Copy} onClick={() => void copy()} aria-label={`${t('mk_copy')}: ${label}`}>
        {t('mk_copy')}
      </Button>
    </div>
  );
}

// The QR picture (the SVG, fetched with the session's token) and its files: PNG and SVG to save, and print
function QrBlock({ campaignId, caption, onNotice, heading }: { campaignId: number | null; caption: string; onNotice: (message: string | null) => void; heading: string }) {
  const { t } = useI18n();
  const preview = useQrPreview(campaignId);
  const [failed, setFailed] = useState<string | null>(null);
  const download = useDownloadQr({
    onSuccess: ({ blob, filename }) => {
      saveBlob(blob, filename);
      setFailed(null);
      onNotice(t('mk_qrSaved', { name: filename }));
    },
    onError: () => setFailed(t('mk_qrFailed')),
  });
  // The blob URL is made and revoked by the effect itself (a render may run twice; only an effect has a cleanup)
  const [made, setMade] = useState<{ blob: Blob; url: string } | null>(null);
  const blob = preview.data?.blob;
  const url = blob && made?.blob === blob ? made.url : null;
  useEffect(() => {
    if (!blob || typeof URL.createObjectURL !== 'function') return;
    const created = URL.createObjectURL(blob);
    // eslint-disable-next-line react-hooks/set-state-in-effect -- the blob URL only exists once the effect made it (and is revoked by its cleanup)
    setMade({ blob, url: created });
    return () => {
      if (typeof URL.revokeObjectURL === 'function') URL.revokeObjectURL(created);
    };
  }, [blob]);
  const ask = (format: QrFormat) => {
    setFailed(null);
    download.mutate({ campaignId, format });
  };

  return (
    <div className="flex flex-col gap-3" data-testid="qr-block">
      <h3 className="text-footnote font-bold text-fg-muted print:hidden">{heading}</h3>
      <div className="flex flex-wrap items-start gap-4">
          <div className="flex size-48 items-center justify-center rounded-card border border-line bg-white p-2 print:size-80 print:border-0">
            {preview.isPending || (blob && !url && typeof URL.createObjectURL === 'function') ? (
              <span className="text-caption text-fg-muted">{t('mk_qrLoading')}</span>
            ) : url ? (
              // eslint-disable-next-line @next/next/no-img-element -- a blob URL of an authenticated image
              <img src={url} alt={t('mk_qrAlt')} className="size-full object-contain" />
            ) : (
              <span className="text-caption text-fg-muted">{t('mk_qrUnavailable')}</span>
            )}
          </div>
          <div className="flex flex-col gap-2 print:hidden">
            <Button variant="secondary" icon={Download} loading={download.isPending && download.variables?.format === 'png'} onClick={() => ask('png')}>
              {t('mk_qrPng')}
            </Button>
            <Button variant="secondary" icon={Download} loading={download.isPending && download.variables?.format === 'svg'} onClick={() => ask('svg')}>
              {t('mk_qrSvg')}
            </Button>
            <Button variant="secondary" icon={Printer} disabled={!url} onClick={() => window.print()}>
              {t('mk_qrPrint')}
            </Button>
            {(preview.isError || failed) && <FormError message={failed ?? t('mk_qrFailed')} />}
          </div>
      </div>
      {/* On paper the link itself is printed under the picture, so the sheet works even when the code cannot be scanned */}
      <p data-testid="qr-caption" className="hidden break-all text-center text-body text-fg print:block">
        {caption}
      </p>
    </div>
  );
}

function CampaignTable({ rows, canManage, onEdit, onDeactivate, onReport, onNotice }: { rows: Campaign[]; canManage: boolean; onEdit: (campaign: Campaign) => void; onDeactivate: (campaign: Campaign) => void; onReport: (campaign: Campaign) => void; onNotice: (message: string | null) => void }) {
  const { t, language } = useI18n();
  const zone = useAccess()?.timezone || DEFAULT_TIMEZONE;
  const download = useDownloadQr({
    onSuccess: ({ blob, filename }) => {
      saveBlob(blob, filename);
      onNotice(t('mk_qrSaved', { name: filename }));
    },
    onError: () => onNotice(t('mk_qrFailed')),
  });
  // One file at a time: every QR button waits, the one that was pressed shows it is busy
  const busy = (id: number, format: QrFormat) => download.isPending && download.variables?.campaignId === id && download.variables.format === format;
  const label = (prefix: string, key: string, fallback: string) => {
    const full = `${prefix}${key}`;
    return KNOWN.has(full) ? t(full as Parameters<Translate>[0]) : fallback;
  };
  return (
    <DataTable caption={t('mk_campaignsTitle')}>
      <thead>
        <tr>
          <Th>{t('mk_colName')}</Th>
          <Th>{t('mk_colChannel')}</Th>
          <Th>{t('mk_colStatus')}</Th>
          <Th>{t('mk_colEnds')}</Th>
          <Th numeric>{t('mk_signups')}</Th>
          <Th numeric>{t('mk_customersOrdered')}</Th>
          <Th numeric>{t('mk_orders')}</Th>
          <Th numeric>{t('mk_revenue')}</Th>
          <Th>
            <span className="sr-only">{t('mk_colActions')}</span>
          </Th>
        </tr>
      </thead>
      <tbody>
        {rows.map((row) => (
          <tr key={row.id}>
            <Td>{row.name}</Td>
            <Td>{label('mk_channel_', row.channel, row.channel_label)}</Td>
            <Td>
              <Pill tone={STATUS_TONE[row.status] ?? 'neutral'}>{label('mk_status_', row.status, row.status_label)}</Pill>
            </Td>
            <Td>{row.ends_at ? formatMoment(row.ends_at, zone) : t('mk_noEnd')}</Td>
            <Td numeric>{formatNumber(row.counts.signups, language)}</Td>
            <Td numeric>{formatNumber(row.counts.customers_ordered, language)}</Td>
            <Td numeric>{formatNumber(row.counts.orders, language)}</Td>
            <Td numeric>{formatMoney(row.counts.revenue, language)}</Td>
            <Td>
              <div className="flex flex-wrap justify-end gap-1">
                {row.links.miniapp && (
                  <>
                    <Button variant="secondary" icon={QrCode} aria-label={`${t('mk_campaignQr')} PNG: ${row.name}`} disabled={download.isPending} loading={busy(row.id, 'png')} onClick={() => download.mutate({ campaignId: row.id, format: 'png' })}>
                      PNG
                    </Button>
                    <Button variant="secondary" icon={QrCode} aria-label={`${t('mk_campaignQr')} SVG: ${row.name}`} disabled={download.isPending} loading={busy(row.id, 'svg')} onClick={() => download.mutate({ campaignId: row.id, format: 'svg' })}>
                      SVG
                    </Button>
                  </>
                )}
                <Button variant="secondary" icon={ChartColumn} aria-label={`${t('cs_cr_open')}: ${row.name}`} onClick={() => onReport(row)}>
                  {t('cs_cr_open')}
                </Button>
                {canManage && (
                  <Button variant="secondary" icon={Pencil} aria-label={`${t('mk_edit')}: ${row.name}`} onClick={() => onEdit(row)}>
                    {t('mk_edit')}
                  </Button>
                )}
                {canManage && row.is_active && (
                  <Button variant="secondary" icon={PowerOff} aria-label={`${t('mk_deactivate')}: ${row.name}`} onClick={() => onDeactivate(row)}>
                    {t('mk_deactivate')}
                  </Button>
                )}
              </div>
            </Td>
          </tr>
        ))}
      </tbody>
    </DataTable>
  );
}

const KNOWN = new Set(['store_qr', 'instagram', 'flyer', 'influencer', 'other'].map((k) => `mk_channel_${k}`).concat(['active', 'scheduled', 'ended', 'inactive'].map((k) => `mk_status_${k}`)));
