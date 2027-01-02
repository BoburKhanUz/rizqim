'use client';

import { useState, type ReactNode } from 'react';
import { FileSpreadsheet, FileText, ShieldAlert } from 'lucide-react';
import { Button, Card, CardSkeletons, EmptyState, Field, fieldClass, FormError, InlineError, Pill, Section } from '@rizqim/ui';
import { ApiError, saveFile } from '@/lib/api/client';
import { downloadStoreStatement, useStoreStatement, type StatementAccountBlock, type StatementDiagnostic, type StatementFormat, type StoreStatement } from '@/lib/api/finance';
import { errorText } from '@/lib/errors';
import { MONTH_NAMES } from '@/lib/format';
import { useT } from '../I18nProvider';
import { ACCOUNT_LABEL, DEFAULT_TIMEZONE, diagnosticsOf, INVARIANT_LABEL, momentInZone, monthPresets, periodProblem, statementMoney as money, todayIn, type PeriodProblem } from './statementModel';
import { day, statusTone } from './storesModel';

const PROBLEM_TEXT = {
  invalid: 'stores_statement_problem_invalid',
  order: 'stores_statement_problem_order',
  future: 'stores_statement_problem_future',
  long: 'stores_statement_problem_long',
} as const satisfies Record<PeriodProblem, string>;

// Davr akti (T2): the "Davr akti" tab of a store's card. Reads GET /admin/finance/stores/{id}/statement (finance.view): the
// numbers the owner sees, plus the store's status and the platform's referral bonuses. Amounts are shown from the decimal
// strings as they came (nothing is added up here). A 409 `statement_unbalanced` shows the diagnostics, never a figure. The
// CSV/Excel buttons exist only for members with the export capability. `timezone` is the store's own zone when the card
// knows it: "today" (the presets, the future check) is the store's day, Asia/Tashkent otherwise.
export function StatementPanel({ storeId, statusLabel, canView, canExport, timezone = DEFAULT_TIMEZONE }: { storeId: number; statusLabel: string; canView: boolean; canExport: boolean; timezone?: string }) {
  const t = useT();
  const today = todayIn(timezone);
  const presets = monthPresets(today);
  const [from, setFrom] = useState(presets[0]!.from);
  const [to, setTo] = useState(presets[0]!.to);
  const [exportError, setExportError] = useState<unknown>(null);
  const [exportNote, setExportNote] = useState<string | null>(null);
  const [exporting, setExporting] = useState<StatementFormat | null>(null);
  const problem = periodProblem(from, to, today);
  const statement = useStoreStatement(storeId, from, to, canView && problem === null);

  if (!canView) return <EmptyState icon={ShieldAlert} title={t('forbidden')} />;

  const pick = (nextFrom: string, nextTo: string) => {
    setFrom(nextFrom);
    setTo(nextTo);
    setExportError(null);
    setExportNote(null);
  };

  const exportFile = async (format: StatementFormat) => {
    setExporting(format);
    setExportError(null);
    setExportNote(null);
    try {
      const file = await downloadStoreStatement(storeId, from, to, format);
      saveFile(file);
      setExportNote(file.rows !== undefined ? t('stores_statement_exportDoneRows', { name: file.name, rows: file.rows }) : t('stores_statement_exportDone', { name: file.name }));
    } catch (error) {
      setExportError(error);
    } finally {
      setExporting(null);
    }
  };

  // A refusal from the statement or from the export: the same diagnostics either way
  const refused = diagnosticsOf(statement.error) ?? diagnosticsOf(exportError);
  const exportMessage = exportError && refused === null ? (exportError instanceof ApiError && exportError.code === 'too_many_rows' ? t('stores_statement_exportTooMany') : errorText(exportError, t)) : null;

  return (
    <>
      <Card className="flex flex-col gap-3">
        <div role="group" aria-label={t('stores_statement_periods')} className="flex flex-wrap gap-2">
          {presets.map((preset) => (
            <Button key={preset.id} variant={from === preset.from && to === preset.to ? 'primary' : 'secondary'} aria-pressed={from === preset.from && to === preset.to} onClick={() => pick(preset.from, preset.to)}>
              {MONTH_NAMES[preset.month - 1]} {preset.year}
            </Button>
          ))}
        </div>
        <div className="flex flex-wrap items-end gap-3">
          <Field label={t('stores_statement_from')} className="w-full sm:w-48">
            {(control) => <input {...control} type="date" className={fieldClass} value={from} onChange={(event) => pick(event.target.value, to)} />}
          </Field>
          <Field label={t('stores_statement_to')} className="w-full sm:w-48">
            {(control) => <input {...control} type="date" className={fieldClass} value={to} onChange={(event) => pick(from, event.target.value)} />}
          </Field>
          {canExport && (
            <div role="group" aria-label={t('stores_statement_exports')} className="flex flex-wrap gap-2">
              <Button variant="secondary" icon={FileText} loading={exporting === 'csv'} disabled={problem !== null || exporting !== null} onClick={() => void exportFile('csv')}>
                {exporting === 'csv' ? t('stores_statement_exporting') : t('stores_statement_exportCsv')}
              </Button>
              <Button variant="secondary" icon={FileSpreadsheet} loading={exporting === 'xlsx'} disabled={problem !== null || exporting !== null} onClick={() => void exportFile('xlsx')}>
                {exporting === 'xlsx' ? t('stores_statement_exporting') : t('stores_statement_exportXlsx')}
              </Button>
            </div>
          )}
        </div>
        {problem && <p role="alert" className="text-footnote font-bold text-danger-soft-fg">{t(PROBLEM_TEXT[problem])}</p>}
        <FormError message={exportMessage} />
        {exportNote && <p role="status" className="text-footnote font-bold text-success-soft-fg">{exportNote}</p>}
        <p className="text-caption text-fg-muted">{t('stores_statement_hint')}</p>
      </Card>

      {problem ? null : refused !== null ? (
        <Diagnostics rows={refused} />
      ) : statement.isError ? (
        <InlineError title={t('stores_statement_loadError')} message={errorText(statement.error, t)} retryLabel={t('retry')} retrying={statement.isFetching} onRetry={() => void statement.refetch()} />
      ) : !statement.isSuccess ? (
        <CardSkeletons count={3} lines={4} label={t('loading')} />
      ) : (
        <StatementBlocks statement={statement.data} statusLabel={statusLabel} />
      )}
    </>
  );
}

// The failed checks of a refused statement: which check, on which account, at which ledger row. Plain text only.
function Diagnostics({ rows }: { rows: StatementDiagnostic[] }) {
  const t = useT();
  return (
    <Section title={t('stores_statement_unbalancedTitle')}>
      <Card className="flex flex-col gap-3" padded={false}>
        <p role="alert" className="px-4 pt-4 text-footnote text-fg">
          {t('stores_statement_unbalancedText')}
        </p>
        <div className="overflow-x-auto">
          <table aria-label={t('stores_statement_diagnostics')} className="w-full min-w-[32rem] border-collapse text-left text-footnote">
            <thead>
              <tr className="border-b border-line text-fg-muted">
                <th scope="col" className="px-4 py-2 font-bold">{t('stores_statement_diag_check')}</th>
                <th scope="col" className="px-4 py-2 font-bold">{t('stores_statement_diag_account')}</th>
                <th scope="col" className="px-4 py-2 font-bold">{t('stores_statement_diag_row')}</th>
                <th scope="col" className="px-4 py-2 font-bold">{t('stores_statement_diag_detail')}</th>
              </tr>
            </thead>
            <tbody>
              {rows.map((row, index) => {
                const label = INVARIANT_LABEL[row.invariant];
                const account = row.account ? ACCOUNT_LABEL[row.account] : undefined;
                return (
                  <tr key={`${row.invariant}-${row.account}-${row.row_id}-${index}`} className="border-b border-line align-top last:border-b-0">
                    <td className="px-4 py-2 text-fg">
                      <span className="font-bold">{label ? t(label) : row.invariant}</span>
                      <span className="ml-2 font-mono text-caption text-fg-muted">{row.invariant}</span>
                    </td>
                    <td className="px-4 py-2 text-fg">{row.account ? (account ? t(account) : row.account) : '—'}</td>
                    <td className="px-4 py-2 font-mono text-fg">{row.row_id ?? '—'}</td>
                    <td className="break-words px-4 py-2 text-fg-muted">{row.detail || '—'}</td>
                  </tr>
                );
              })}
            </tbody>
          </table>
        </div>
      </Card>
    </Section>
  );
}

function StatementBlocks({ statement, statusLabel }: { statement: StoreStatement; statusLabel: string }) {
  const t = useT();
  const { store, period, accounts, summary, net, info, platform } = statement;
  // Who took the money: RIZQIM, the restaurant, or (a value this screen does not know) the code as it came
  const collectedBy = (who: string) => (who === 'platform' ? t('stores_statement_collectedBy_platform') : who === 'store' ? t('stores_statement_collectedBy_store') : who);
  const head: Array<[string, ReactNode]> = [
    [t('stores_statement_headStatus'), <Pill key="status" tone={statusTone(store.status)}>{statusLabel || store.status}</Pill>],
    [t('stores_statement_legalName'), store.legal_name ?? '—'],
    [t('stores_statement_tin'), store.tax_number ?? '—'],
    [t('stores_statement_period'), `${day(period.from)} — ${day(period.to)}`],
    [t('stores_statement_timezone'), period.timezone],
    [t('stores_statement_generated'), momentInZone(period.generated_at, period.timezone)],
  ];
  return (
    <>
      <Section title={store.name}>
        <Card className="flex flex-col gap-3">
          {period.is_open && (
            <p className="flex flex-wrap items-center gap-2 text-footnote text-fg-muted">
              <Pill tone="warning">{t('stores_statement_open')}</Pill>
              {t('stores_statement_openHint')}
            </p>
          )}
          <dl className="grid grid-cols-1 gap-x-4 gap-y-2 text-footnote sm:grid-cols-[auto_1fr]">
            {head.map(([label, value]) => (
              <div key={label} className="sm:contents">
                <dt className="text-fg-muted">{label}</dt>
                <dd className="break-words text-fg">{value}</dd>
              </div>
            ))}
          </dl>
        </Card>
      </Section>

      <AccountBlock title={t('stores_statement_accountWallet')} testId="statement-wallet" account={accounts.wallet} />
      <AccountBlock title={t('stores_statement_accountDebt')} testId="statement-debt" account={accounts.debt} />

      <Section title={t('stores_statement_summary')}>
        <Card padded={false}>
          <div className="overflow-x-auto">
            <table aria-label={t('stores_statement_summary')} className="w-full border-collapse text-left text-footnote max-sm:[&_:is(td,th)]:px-2 sm:min-w-[28rem]">
              <thead>
                <tr className="border-b border-line text-fg-muted">
                  <th scope="col" className="px-4 py-2 font-bold">{t('stores_statement_colLine')}</th>
                  <th scope="col" className="px-4 py-2 text-right font-bold">{t('stores_statement_colAmount')}</th>
                  <th scope="col" className="px-4 py-2 text-right font-bold">{t('stores_statement_colEffect')}</th>
                </tr>
              </thead>
              <tbody>
                {summary.map((row) => (
                  <tr key={row.key} className="border-b border-line last:border-b-0">
                    <td className="px-4 py-2 text-fg">{row.label}</td>
                    <td className="px-4 py-2 text-right text-fg whitespace-nowrap" data-testid={`summary-${row.key}`}>{money(row.amount)}</td>
                    <td className="px-4 py-2 text-right text-fg whitespace-nowrap" data-testid={`summary-effect-${row.key}`}>{money(row.net_effect)}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </Card>
      </Section>

      <Section title={t('stores_statement_net')}>
        <Card data-testid="statement-net">
          <dl className="grid grid-cols-1 gap-x-4 gap-y-2 text-footnote sm:grid-cols-[auto_1fr]">
            <div className="sm:contents">
              <dt className="text-fg-muted">{t('stores_statement_opening')}</dt>
              <dd className="text-fg">{money(net.opening)}</dd>
            </div>
            <div className="sm:contents">
              <dt className="text-fg-muted">{t('stores_statement_netChange')}</dt>
              <dd className="text-fg">{money(net.change)}</dd>
            </div>
            <div className="sm:contents">
              <dt className="text-fg-muted">{t('stores_statement_closing')}</dt>
              <dd className="font-bold text-fg">{money(net.closing)}</dd>
            </div>
          </dl>
        </Card>
      </Section>

      <Section title={t('stores_statement_info')}>
        <Card className="flex flex-col gap-3" data-testid="statement-info">
          <p className="text-caption text-fg-muted">{t('stores_statement_infoHint')}</p>
          <dl className="grid grid-cols-1 gap-x-4 gap-y-2 text-footnote sm:grid-cols-[auto_1fr]">
            {(
              [
                [t('stores_statement_info_delivered'), String(info.delivered_count)],
                [t('stores_statement_info_revenue'), money(info.revenue)],
                [t('stores_statement_info_platform'), money(info.platform_collected)],
                [t('stores_statement_info_store'), money(info.store_collected)],
                [t('stores_statement_info_discounts'), money(info.discounts)],
                [t('stores_statement_info_delivery'), money(info.delivery_fees)],
                [t('stores_statement_info_refunded'), money(info.partially_refunded)],
              ] as Array<[string, string]>
            ).map(([label, value]) => (
              <div key={label} className="sm:contents">
                <dt className="text-fg-muted">{label}</dt>
                <dd className="text-fg">{value}</dd>
              </div>
            ))}
          </dl>
          {info.by_method.length > 0 && (
            <ul aria-label={t('stores_statement_byMethod')} className="divide-y divide-line text-footnote">
              {info.by_method.map((row) => (
                <li key={`${row.method}-${row.collected_by}`} className="flex flex-wrap items-center gap-x-3 gap-y-1 py-2">
                  <span className="font-bold text-fg">{row.method}</span>
                  <span className="text-fg-muted">{collectedBy(row.collected_by)}</span>
                  <span className="text-fg-muted">{t('stores_statement_lineCount', { count: row.count })}</span>
                  <span className="ml-auto text-fg">{money(row.amount)}</span>
                </li>
              ))}
            </ul>
          )}
        </Card>
      </Section>

      <Section title={t('stores_statement_platform')}>
        <Card data-testid="statement-referral">
          <dl className="grid grid-cols-1 gap-x-4 gap-y-2 text-footnote sm:grid-cols-[auto_1fr]">
            <div className="sm:contents">
              <dt className="text-fg-muted">{t('stores_statement_referralBonus')}</dt>
              <dd className="font-bold text-fg">{money(platform.referral_bonus.amount)}</dd>
            </div>
          </dl>
          <p className="mt-2 text-caption text-fg-muted">{t('stores_statement_referralText', { count: platform.referral_bonus.count })}</p>
        </Card>
      </Section>
    </>
  );
}

function AccountBlock({ title, testId, account }: { title: string; testId: string; account: StatementAccountBlock }) {
  const t = useT();
  return (
    <Section title={title}>
      <Card padded={false} data-testid={testId}>
        <div className="overflow-x-auto">
          <table aria-label={title} className="w-full border-collapse text-left text-footnote max-sm:[&_:is(td,th)]:px-2 sm:min-w-[28rem]">
            <thead>
              <tr className="border-b border-line text-fg-muted">
                <th scope="col" className="px-4 py-2 font-bold">{t('stores_statement_colLine')}</th>
                <th scope="col" className="px-4 py-2 text-right font-bold">{t('stores_statement_colCount')}</th>
                <th scope="col" className="px-4 py-2 text-right font-bold">{t('stores_statement_colAmount')}</th>
              </tr>
            </thead>
            <tbody>
              <tr className="border-b border-line bg-surface-muted">
                <th scope="row" className="px-4 py-2 font-bold text-fg">{t('stores_statement_opening')}</th>
                <td />
                <td className="px-4 py-2 text-right font-bold text-fg whitespace-nowrap" data-testid={`${testId}-opening`}>{money(account.opening)}</td>
              </tr>
              {account.lines.map((line) => (
                <tr key={line.key} className="border-b border-line">
                  <td className="px-4 py-2 text-fg">{line.label}</td>
                  <td className="px-4 py-2 text-right text-fg-muted">{line.count}</td>
                  <td className="px-4 py-2 text-right text-fg whitespace-nowrap" data-testid={`${testId}-${line.key}`}>{money(line.amount)}</td>
                </tr>
              ))}
              <tr className="border-b border-line">
                <th scope="row" className="px-4 py-2 font-bold text-fg">{t('stores_statement_movement')}</th>
                <td className="px-4 py-2 text-right text-fg-muted">{t('stores_statement_rows', { count: account.rows_count })}</td>
                <td className="px-4 py-2 text-right text-fg whitespace-nowrap" data-testid={`${testId}-movement`}>{money(account.movement)}</td>
              </tr>
              <tr className="bg-surface-muted">
                <th scope="row" className="px-4 py-2 font-bold text-fg">{t('stores_statement_closing')}</th>
                <td />
                <td className="px-4 py-2 text-right font-bold text-fg whitespace-nowrap" data-testid={`${testId}-closing`}>{money(account.closing)}</td>
              </tr>
            </tbody>
          </table>
        </div>
      </Card>
    </Section>
  );
}
