'use client';

import { useState } from 'react';
import Link from 'next/link';
import { ExternalLink, RefreshCw } from 'lucide-react';
import { Button, FormError, InlineError, Skeleton, buttonClasses, formatMoney, type Language } from '@rizqim/ui';
import { useFiscalRebuildPreview, type FiscalRebuildPreview } from '@rizqim/staff';
import type { Translate } from '@/i18n';
import { useI18n } from '../I18nProvider';
import { labelFor } from '../reports/format';
import { Pill } from '../reports/ui';
import { isFinalRefusal, reasonText, refusalText } from './receiptRefusal';
import { isNamedIn, StepHeading } from './WhatHappened';

type OldLine = FiscalRebuildPreview['old_lines'][number];
type NewLine = NonNullable<FiscalRebuildPreview['new_lines']>[number];
export interface RegimeChange {
  stored: string | null;
  current: string | null;
}

// "Tuzatib qayta yuborish": what the receipt says now and what today's menu would make of it, side by side; it goes only on the
// person's yes. Whatever the preview answers, sending stays possible unless the receipt is not one to send any more.
export function RebuildStep({
  uuid,
  error,
  regimeAsked,
  canEditMenu,
  busy,
  failure,
  onSend,
  onBack,
  onOpenTab,
}: {
  uuid: string;
  // The provider's reason: it may name the wrong line
  error: string | null;
  // 409 `tax_regime_changed`: a server that does not send under the regime of the sale's day; only today's is left
  regimeAsked: RegimeChange | null;
  canEditMenu: boolean;
  busy: boolean;
  failure: string | null;
  onSend: (acceptRegimeChange: boolean) => void;
  onBack: () => void;
  onOpenTab: (tab: 'readiness' | 'settings') => void;
}) {
  const { t, language } = useI18n();
  const preview = useFiscalRebuildPreview(uuid);
  // The regime of the sale's day stays unless the person chooses today's
  const [today, setToday] = useState(false);
  const data = preview.data;
  const lines = data?.can_rebuild ? data.new_lines : null;
  const blocked = data && !lines ? data.blocked_reason : null;
  // No VAT of today's regime: there is nothing to choose (the same regime, or a refund, which keeps its sale's)
  const seen = data?.can_rebuild && data.current_regime_vat_total ? data.tax_regime : null;
  const regime = regimeAsked ?? seen;
  const changed = data !== undefined && lines !== null && (lines.length !== data.old_lines.length || lines.some((line, index) => changesOf(data.old_lines[index]!, line, t, language).length > 0));
  const acceptToday = regime !== null && today;
  // An advance, a voucher, a debt paid back, or a receipt that only got no answer: nothing is wrong with sending it as it is
  const unchanged = blocked === 'not_rebuildable' || blocked === 'only_unanswered';
  const sendable = !preview.isPending && !isFinalRefusal(blocked) && blocked !== 'receipt_busy';

  return (
    <div className="flex flex-col gap-4">
      <StepHeading>{t('fiscal_rc_rb_title')}</StepHeading>
      {preview.isPending ? (
        <div role="status" aria-busy="true">
          <Skeleton className="h-40 w-full" />
        </div>
      ) : !data ? (
        <InlineError title={t('fiscal_rc_rb_previewFailed')} message={refusalText(preview.error, t, language)} retryLabel={t('retry')} retrying={preview.isFetching} onRetry={() => void preview.refetch()} />
      ) : lines ? (
        <>
          <p className="text-footnote text-fg-muted">{t('fiscal_rc_rb_note', { total: formatMoney(data.total, language) })}</p>
          {!changed && (
            <p role="note" className="rounded-control bg-warning-soft px-3 py-2.5 text-footnote text-warning-soft-fg">
              {t('fiscal_rc_rb_same')}
            </p>
          )}
          <Comparison old={data.old_lines} lines={lines} error={error} canEditMenu={canEditMenu} onOpenSettings={() => onOpenTab('settings')} />
          <OldAndNew label={t('fiscal_rc_vat')} old={formatMoney(data.vat_total.old, language)} now={formatMoney((regime && today && data.current_regime_vat_total) || data.vat_total.new || data.vat_total.old, language)} />
        </>
      ) : (
        <div role="note" className={`flex flex-col items-start gap-2 break-words rounded-control px-3 py-2.5 text-footnote ${unchanged ? 'bg-surface-2 text-fg' : 'bg-warning-soft text-warning-soft-fg'}`}>
          <p>{reasonText(blocked, data.blocked_message, t, language)}</p>
          {sendable && !unchanged && <p>{t('fiscal_rc_rb_sameLines')}</p>}
          {blocked === 'mxik_missing' && (
            <Button variant="secondary" onClick={() => onOpenTab('readiness')}>
              {t('fiscal_rc_rb_openReadiness')}
            </Button>
          )}
        </div>
      )}

      {data && (
        <Button variant="ghost" icon={RefreshCw} loading={preview.isRefetching} onClick={() => void preview.refetch()}>
          {t('fiscal_rc_rb_refresh')}
        </Button>
      )}

      {regime && sendable && (
        <fieldset disabled={busy} className="flex flex-col gap-1 rounded-control bg-warning-soft px-3 py-2.5 text-warning-soft-fg">
          <legend className="sr-only">{t('fiscal_rc_regime')}</legend>
          <p className="text-footnote font-bold">{t('fiscal_rc_rb_regime')}</p>
          <RegimeOption checked={!today} onChoose={() => setToday(false)} label={t('fiscal_rc_rb_regimeOfSale')} regime={regime.stored} vat={data?.can_rebuild ? data.vat_total.new : null} />
          <RegimeOption checked={today} onChoose={() => setToday(true)} label={t('fiscal_rc_rb_regimeOfToday')} regime={regime.current} vat={data?.can_rebuild ? data.current_regime_vat_total : null} />
          {today && lines && <p className="text-footnote">{t('fiscal_rc_rb_regimeLines')}</p>}
          <p className="text-footnote">{t('fiscal_rc_rb_regimeHint')}</p>
        </fieldset>
      )}

      <FormError message={failure} />
      <div className="flex gap-2 [&>*]:flex-1">
        <Button variant="secondary" onClick={onBack} disabled={busy}>
          {t('fiscal_rc_back')}
        </Button>
        {sendable && (
          <Button onClick={() => onSend(acceptToday)} loading={busy} disabled={regimeAsked !== null && !today}>
            {changed || acceptToday ? t('fiscal_rc_rb_send') : t('fiscal_rc_retry')}
          </Button>
        )}
      </div>
    </div>
  );
}

function RegimeOption({ checked, onChoose, label, regime, vat }: { checked: boolean; onChoose: () => void; label: string; regime: string | null; vat: string | null | undefined }) {
  const { t, language } = useI18n();
  return (
    <label className="flex min-h-11 cursor-pointer items-start gap-3 py-2">
      <input type="radio" name="fiscal-regime" checked={checked} onChange={onChoose} className="mt-0.5 size-5 shrink-0 accent-[var(--rz-brand)]" />
      <span className="flex min-w-0 flex-col break-words text-footnote">
        <span className="text-body font-bold">{label}</span>
        <span>{labelFor(t, 'fiscal_regime_', regime)}</span>
        {vat && <span>{t('fiscal_rc_rb_regimeVat', { vat: formatMoney(vat, language) })}</span>}
      </span>
    </label>
  );
}

interface Change {
  label: string;
  old: string;
  now: string;
}

const vatOf = (line: OldLine | NewLine, t: Translate, language: Language) => (line.no_vat ? t('fiscal_rc_noVat') : `${Number(line.vat_rate)}% · ${formatMoney(line.vat_amount, language)}`);

// What is not the same on the two; the sum, the quantity and the price never change (409 `sale_changed`)
function changesOf(old: OldLine, line: NewLine, t: Translate, language: Language): Change[] {
  return [
    { label: t('fiscal_rc_lineName'), old: old.name, now: line.name },
    { label: t('fiscal_rc_lineMxik'), old: old.mxik_code, now: line.mxik_code },
    { label: t('fiscal_rc_rb_package'), old: old.package_code ?? '', now: line.package_code ?? '' },
    { label: t('fiscal_rc_rb_unit'), old: old.unit, now: line.unit },
    { label: t('fiscal_rc_lineVat'), old: vatOf(old, t, language), now: vatOf(line, t, language) },
  ].filter((change) => change.old !== change.now);
}

// Line by line while they are the same lines; a dish whose set was split otherwise has no pair, so the two lists stand whole
function Comparison({ old, lines, error, canEditMenu, onOpenSettings }: { old: OldLine[]; lines: NewLine[]; error: string | null; canEditMenu: boolean; onOpenSettings: () => void }) {
  const { t, language } = useI18n();
  const paired = old.length === lines.length && old.every((line, index) => Number(line.amount) === Number(lines[index]!.amount));
  const isWrong = (line: NewLine, index: number) => isNamedIn(error, line) || (paired && isNamedIn(error, old[index]!));
  const anyWrong = lines.some(isWrong);

  return (
    <>
      {!paired && (
        <section aria-label={t('fiscal_rc_rb_old')}>
          <h4 className="mb-1 text-footnote font-bold text-fg-muted">{t('fiscal_rc_rb_old')}</h4>
          <ul className="flex flex-col gap-2">
            {old.map((line, index) => (
              <li key={index} className="rounded-control border border-line p-3 text-footnote">
                <LineHead line={line} />
                <span className="break-all font-mono text-fg-muted">{line.mxik_code || '—'}</span>
              </li>
            ))}
          </ul>
        </section>
      )}
      <section aria-label={paired ? t('fiscal_rc_lines') : t('fiscal_rc_rb_new')}>
        {!paired && <h4 className="mb-1 text-footnote font-bold text-fg-muted">{t('fiscal_rc_rb_new')}</h4>}
        <ul className="flex flex-col gap-2">
          {lines.map((line, index) => {
            const changes = paired ? changesOf(old[index]!, line, t, language) : [];
            const wrong = isWrong(line, index);
            const fixable = wrong || !anyWrong;
            return (
              <li key={index} className="flex flex-col items-stretch gap-2 rounded-control border border-line p-3 text-footnote">
                <LineHead line={line} />
                {wrong && (
                  <span>
                    <Pill tone="danger">{t('fiscal_rc_wrongLine')}</Pill>
                  </span>
                )}
                {!paired ? (
                  <span className="break-all font-mono text-fg-muted">{line.mxik_code || '—'}</span>
                ) : changes.length === 0 ? (
                  <span className="text-fg-muted">
                    {t('fiscal_rc_rb_noChange')}
                    <span className="block break-all font-mono">{line.mxik_code}</span>
                  </span>
                ) : (
                  changes.map((change) => <OldAndNew key={change.label} {...change} />)
                )}
                {fixable && line.product_id !== null && canEditMenu && (
                  <Link
                    href={`/menu/${line.product_id}`}
                    target="_blank"
                    aria-label={t('fiscal_rc_rb_fixAria', { name: line.name })}
                    className={buttonClasses({ variant: 'secondary' })}
                  >
                    <ExternalLink aria-hidden="true" className="size-4 shrink-0" />
                    {t('fiscal_rc_rb_fix')}
                  </Link>
                )}
                {wrong && line.product_id === null && (
                  <>
                    <span className="text-fg">{t('fiscal_rc_rb_fixService')}</span>
                    <Button variant="secondary" onClick={onOpenSettings}>
                      {t('fiscal_rc_rb_openSettings')}
                    </Button>
                  </>
                )}
              </li>
            );
          })}
        </ul>
        {canEditMenu && lines.some((line) => line.product_id !== null) && <p className="mt-2 text-footnote text-fg-muted">{t('fiscal_rc_rb_fixHint')}</p>}
      </section>
    </>
  );
}

function LineHead({ line }: { line: OldLine | NewLine }) {
  const { language } = useI18n();
  return (
    <span className="flex items-start justify-between gap-3">
      <span className="min-w-0 break-words font-bold text-fg">{line.name}</span>
      <span className="shrink-0 font-bold text-fg">{formatMoney(line.amount, language)}</span>
    </span>
  );
}

function OldAndNew({ label, old, now }: Change) {
  const { t } = useI18n();
  return (
    <dl aria-label={label} className="grid grid-cols-[auto_1fr] gap-x-3 gap-y-0.5 rounded-control bg-surface-2 px-3 py-2 text-footnote">
      <dt className="col-span-2 font-bold text-fg-muted">{label}</dt>
      <dt className="text-fg-muted">{t('fiscal_rc_rb_old')}</dt>
      <dd className="break-words text-fg-muted">{old || '—'}</dd>
      <dt className="text-fg-muted">{t('fiscal_rc_rb_new')}</dt>
      <dd className="break-words font-bold text-fg">{now || '—'}</dd>
    </dl>
  );
}
