'use client';

import type { ReactNode } from 'react';
import { MANUAL_FISCAL_PROVIDER, type FiscalReceipt, type FiscalRevision, type FiscalWaysOut } from '@rizqim/staff';
import { formatDateTime, formatMoney } from '@rizqim/ui';
import { useI18n } from '../I18nProvider';
import { Pill } from '../reports/ui';

// Why a receipt is not registered, in plain words, and what was sent before. Only for a server with the ways out of a refused
// receipt (readWaysOut).

const isOpen = (receipt: Pick<FiscalReceipt, 'status'>) => receipt.status === 'pending' || receipt.status === 'failed';

export function Box({ tone, role = 'note', children }: { tone: 'danger' | 'warning' | 'neutral'; role?: 'note' | 'alert' | 'status'; children: ReactNode }) {
  const color = { danger: 'bg-danger-soft text-danger-soft-fg', warning: 'bg-warning-soft text-warning-soft-fg', neutral: 'bg-surface-2 text-fg' }[tone];
  return (
    <div role={role} className={`flex flex-col gap-1 break-words rounded-control px-3 py-2.5 text-footnote ${color}`}>
      {children}
    </div>
  );
}

export function WhatHappened({ receipt, ways }: { receipt: FiscalReceipt; ways: FiscalWaysOut }) {
  const { t } = useI18n();
  if (receipt.status === 'withdrawn') return <Box tone="neutral">{t('fiscal_rc_withdrawnText')}</Box>;
  if (receipt.provider === MANUAL_FISCAL_PROVIDER) return <Box tone="neutral">{t('fiscal_rc_manualText')}</Box>;
  if (!isOpen(receipt)) return null;
  const error = receipt.error || t('fiscal_rc_noReason');
  return (
    <>
      {(ways.failureKind !== null || receipt.error) && (
        <Box tone={ways.failureKind === 'unanswered' ? 'warning' : 'danger'} role="alert">
          {ways.failureKind === 'refused' && <p className="font-bold">{t('fiscal_rc_why_refused', { error })}</p>}
          {ways.failureKind === 'internal' && <p className="font-bold">{t('fiscal_rc_why_internal', { error })}</p>}
          {ways.failureKind === 'unanswered' && <p className="font-bold">{t('fiscal_rc_why_unanswered')}</p>}
          {(ways.failureKind === 'unanswered' || ways.failureKind === null) && receipt.error && (
            <p>
              {t('fiscal_rc_error')}: {receipt.error}
            </p>
          )}
          {receipt.type !== 'refund' && <p>{t('fiscal_rc_moneyTaken')}</p>}
        </Box>
      )}
      {ways.mayBeRegistered && <Box tone="warning">{t('fiscal_rc_mayBe')}</Box>}
    </>
  );
}

// A fact in a <dl>; one that is not known is left out
export function Row({ label, value, mono }: { label: string; value: string | null | undefined; mono?: boolean }) {
  if (value === null || value === undefined || value === '') return null;
  return (
    <>
      <dt className="text-fg-muted">{label}</dt>
      <dd className={mono ? 'break-all font-mono text-fg' : 'min-w-0 break-words text-fg'}>{value}</dd>
    </>
  );
}

// A line the provider's reason names, by its code or its quoted name
export const isNamedIn = (error: string | null, line: { name: string; mxik_code: string }): boolean =>
  error !== null && ((line.mxik_code !== '' && error.includes(line.mxik_code)) || error.includes(`"${line.name}"`));

const text = (value: unknown): string => (typeof value === 'string' || typeof value === 'number' ? String(value) : '');

export function RevisionHistory({ revisions }: { revisions: FiscalRevision[] }) {
  const { t, language } = useI18n();
  if (revisions.length === 0) return null;
  return (
    <section aria-label={t('fiscal_rc_hist')}>
      <h3 className="mb-1 text-body font-bold text-fg">{t('fiscal_rc_hist')}</h3>
      <ol className="flex flex-col gap-2">
        {revisions.map((kept) => {
          const at = formatDateTime(kept.replaced_at, language);
          const by = kept.by_rizqim ? 'RIZQIM' : kept.replaced_by?.name;
          return (
            <li key={kept.revision} className="flex flex-col gap-1.5 rounded-control border border-line p-3 text-footnote">
              <span className="flex flex-wrap items-center gap-2">
                <span className="font-bold text-fg">{t('fiscal_rc_histItem', { n: kept.revision + 1 })}</span>
                {kept.failure_kind && <Pill tone={kept.failure_kind === 'unanswered' ? 'warning' : 'danger'}>{t(`fiscal_rc_kind_${kept.failure_kind}`)}</Pill>}
              </span>
              <span className="text-fg-muted">{by ? t('fiscal_rc_histReplacedBy', { at, name: by }) : t('fiscal_rc_histReplaced', { at })}</span>
              {kept.error && <span className="break-words text-fg">{kept.error}</span>}
              <ul className="flex flex-col gap-1">
                {kept.lines.map((line, index) => (
                  <li key={index} className="flex items-start justify-between gap-3">
                    <span className="min-w-0 break-words text-fg">
                      {text(line.name) || '—'}
                      {text(line.mxik_code) && <span className="block break-all font-mono text-fg-muted">{text(line.mxik_code)}</span>}
                    </span>
                    <span className="shrink-0 font-bold text-fg">{formatMoney(text(line.amount) || '0', language)}</span>
                  </li>
                ))}
              </ul>
              <span className="text-fg-muted">
                {t('fiscal_rc_vat')}: {formatMoney(kept.vat_total, language)} · {t('fiscal_rc_colAttempts')}: {kept.attempts}
              </span>
            </li>
          );
        })}
      </ol>
    </section>
  );
}

// A step's heading takes the focus: the button that opened it is gone
export function StepHeading({ children }: { children: ReactNode }) {
  return (
    <h3 ref={focusOnce} tabIndex={-1} className="text-body font-bold text-fg outline-none">
      {children}
    </h3>
  );
}
const focusOnce = (heading: HTMLHeadingElement | null) => heading?.focus();
