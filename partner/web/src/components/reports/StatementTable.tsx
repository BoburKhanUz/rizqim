'use client';

import { cx, formatNumber, type Language } from '@rizqim/ui';
import { useI18n } from '../I18nProvider';
import { formatDay } from './format';
import { paymentMethodLabel } from '@rizqim/staff';
import { formatDecimal, formatInZone, isZeroDecimal, type Statement, type StatementAccount } from './statementApi';
import { STATEMENT_LINE_LABELS, STATEMENT_SUMMARY_LABELS, type StatementLabels } from './statementLabels';

// The statement as one document: header, the two accounts, the summary, the net position and the "Ma'lumot uchun" block.
// Used by the Moliya tab and by the print page, so both show the same JSON the same way. Money is the server's string,
// only grouped for reading (formatDecimal); no total or difference is computed here.

// A line's name: the server's own label in Uzbek; in ru/en the panel's words for its key (the server's label when the
// key is one this panel does not know yet)
function lineLabel(language: Language, labels: StatementLabels, key: string, label: string): string {
  return language === 'uz' ? label : (labels[key]?.[language] ?? label);
}

const th = 'px-3 py-2 text-footnote font-bold text-fg-muted';
const td = 'px-3 py-2 text-body text-fg';

export function StatementHeader({ data }: { data: Statement }) {
  const { t, language } = useI18n();
  const { store, period } = data;
  return (
    <header className="flex flex-col gap-2">
      <div className="flex flex-wrap items-center gap-3">
        <h2 className="text-headline font-extrabold text-fg">{store.name}</h2>
        {period.is_open && (
          <span className="rounded-control bg-warning-soft px-2.5 py-1 text-footnote font-bold text-warning-soft-fg">{t('st_open')}</span>
        )}
      </div>
      <dl className="grid grid-cols-1 gap-x-6 gap-y-1 text-body sm:grid-cols-2">
        {store.legal_name && (
          <div className="flex gap-2">
            <dt className="text-fg-muted">{t('st_legalName')}:</dt>
            <dd className="font-medium text-fg">{store.legal_name}</dd>
          </div>
        )}
        {store.tax_number && (
          <div className="flex gap-2">
            <dt className="text-fg-muted">{t('st_taxNumber')}:</dt>
            <dd className="font-medium text-fg">{store.tax_number}</dd>
          </div>
        )}
        <div className="flex gap-2">
          <dt className="text-fg-muted">{t('st_periodLabel')}:</dt>
          <dd className="font-medium text-fg">{t('st_rangeLabel', { from: formatDay(period.from, language), to: formatDay(period.to, language) })}</dd>
        </div>
        <div className="flex gap-2">
          <dt className="text-fg-muted">{t('st_timezone')}:</dt>
          <dd className="font-medium text-fg">{period.timezone}</dd>
        </div>
      </dl>
      {period.is_open && <p className="text-footnote text-fg-muted">{t('st_openNote')}</p>}
    </header>
  );
}

function AccountTable({ title, account, showZero }: { title: string; account: StatementAccount; showZero: boolean }) {
  const { t, language } = useI18n();
  const lines = showZero ? account.lines : account.lines.filter((line) => !isZeroDecimal(line.amount) || line.count > 0);
  return (
    <section className="flex flex-col gap-2 break-inside-avoid">
      <h3 className="text-title font-bold text-fg">{title}</h3>
      <div className="overflow-x-auto rounded-card border border-line print:border-0">
        <table aria-label={title} className="w-full min-w-96 border-collapse">
          <thead>
            <tr className="border-b border-line text-left">
              <th scope="col" className={th}>{t('st_colLine')}</th>
              <th scope="col" className={cx(th, 'text-right')}>{t('st_colCount')}</th>
              <th scope="col" className={cx(th, 'text-right')}>{t('st_colAmount')}</th>
            </tr>
          </thead>
          <tbody>
            <tr className="border-b border-line bg-surface-2 font-bold print:bg-transparent">
              <td className={td}>{t('st_opening')}</td>
              <td className={td} />
              <td className={cx(td, 'text-right tabular-nums')}>{formatDecimal(account.opening, language)}</td>
            </tr>
            {lines.map((line) => (
              <tr key={line.key} className="border-b border-line">
                <td className={td}>{lineLabel(language, STATEMENT_LINE_LABELS, line.key, line.label)}</td>
                <td className={cx(td, 'text-right tabular-nums text-fg-muted')}>{formatNumber(line.count, language)}</td>
                <td className={cx(td, 'text-right tabular-nums')}>{formatDecimal(line.amount, language)}</td>
              </tr>
            ))}
            {lines.length === 0 && (
              <tr className="border-b border-line">
                <td colSpan={3} className={cx(td, 'text-fg-muted')}>{t('st_allZero')}</td>
              </tr>
            )}
            <tr className="border-b border-line">
              <td className={cx(td, 'font-bold')}>{t('st_movement')}</td>
              <td className={cx(td, 'text-right tabular-nums text-fg-muted')}>{formatNumber(account.rows_count, language)}</td>
              <td className={cx(td, 'text-right tabular-nums')}>{formatDecimal(account.movement, language)}</td>
            </tr>
            <tr className="bg-surface-2 font-bold print:bg-transparent">
              <td className={td}>{t('st_closing')}</td>
              <td className={td} />
              <td className={cx(td, 'text-right tabular-nums')}>{formatDecimal(account.closing, language)}</td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>
  );
}

export function StatementBody({ data, showZero }: { data: Statement; showZero: boolean }) {
  const { t, language } = useI18n();
  const { summary, net, info, period } = data;
  // The method in the person's language; one without a name is shown as the server sent it
  const methodLabel = (method: string) => paymentMethodLabel(method, language) || method;
  const collectedBy = (who: string) => (who === 'platform' ? t('st_by_platform') : who === 'store' ? t('st_by_store') : who);
  return (
    <div className="flex flex-col gap-6">
      <div className="grid grid-cols-1 gap-6 lg:grid-cols-2 print:grid-cols-1">
        <AccountTable title={t('st_wallet')} account={data.accounts.wallet} showZero={showZero} />
        <AccountTable title={t('st_debt')} account={data.accounts.debt} showZero={showZero} />
      </div>

      <section className="flex flex-col gap-2 break-inside-avoid">
        <h3 className="text-title font-bold text-fg">{t('st_summary')}</h3>
        <div className="overflow-x-auto rounded-card border border-line print:border-0">
          <table aria-label={t('st_summary')} className="w-full min-w-96 border-collapse">
            <thead>
              <tr className="border-b border-line text-left">
                <th scope="col" className={th}>{t('st_colLine')}</th>
                <th scope="col" className={cx(th, 'text-right')}>{t('st_colAmount')}</th>
                <th scope="col" className={cx(th, 'text-right')}>{t('st_colEffect')}</th>
              </tr>
            </thead>
            <tbody>
              {summary.map((row) => (
                <tr key={row.key} className="border-b border-line last:border-b-0">
                  <td className={td}>{lineLabel(language, STATEMENT_SUMMARY_LABELS, row.key, row.label)}</td>
                  <td className={cx(td, 'text-right tabular-nums')}>{formatDecimal(row.amount, language)}</td>
                  <td className={cx(td, 'text-right tabular-nums')}>{formatDecimal(row.net_effect, language)}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </section>

      <section className="flex flex-col gap-2 break-inside-avoid">
        <h3 className="text-title font-bold text-fg">{t('st_net')}</h3>
        <dl className="grid grid-cols-1 gap-3 sm:grid-cols-3">
          {([['st_netOpening', net.opening], ['st_netChange', net.change], ['st_netClosing', net.closing]] as const).map(([key, value]) => (
            <div key={key} className="rounded-card border border-line p-3">
              <dt className="text-footnote font-bold text-fg-muted">{t(key)}</dt>
              <dd className="text-headline font-extrabold tabular-nums text-fg">{formatDecimal(value, language)}</dd>
            </div>
          ))}
        </dl>
      </section>

      <section aria-label={t('st_info')} className="flex flex-col gap-2 rounded-card border border-dashed border-line p-4 break-inside-avoid">
        <h3 className="text-title font-bold text-fg-muted">{t('st_info')}</h3>
        <p className="text-footnote text-fg-muted">{t('st_infoNote')}</p>
        <dl className="grid grid-cols-1 gap-x-6 gap-y-1 text-body sm:grid-cols-2">
          {(
            [
              ['st_delivered', formatNumber(info.delivered_count, language)],
              ['st_revenue', formatDecimal(info.revenue, language)],
              ['st_platformCollected', formatDecimal(info.platform_collected, language)],
              ['st_storeCollected', formatDecimal(info.store_collected, language)],
              ['st_discounts', formatDecimal(info.discounts, language)],
              ['st_deliveryFees', formatDecimal(info.delivery_fees, language)],
              ['st_partiallyRefunded', formatDecimal(info.partially_refunded, language)],
            ] as const
          ).map(([key, value]) => (
            <div key={key} className="flex justify-between gap-3 border-b border-line py-1">
              <dt className="text-fg-muted">{t(key)}</dt>
              <dd className="font-medium tabular-nums text-fg">{value}</dd>
            </div>
          ))}
        </dl>
        {info.by_method.length > 0 && (
          <div className="flex flex-col gap-1">
            <p className="text-footnote font-bold text-fg-muted">{t('st_byMethod')}</p>
            <ul className="flex flex-col text-body">
              {info.by_method.map((row) => (
                <li key={`${row.method}:${row.collected_by}`} className="flex justify-between gap-3 border-b border-line py-1">
                  <span className="text-fg-muted">
                    {methodLabel(row.method)} · {collectedBy(row.collected_by)} · {formatNumber(row.count, language)}
                  </span>
                  <span className="font-medium tabular-nums text-fg">{formatDecimal(row.amount, language)}</span>
                </li>
              ))}
            </ul>
          </div>
        )}
      </section>

      <footer className="flex flex-col gap-1 text-footnote text-fg-muted">
        <p>{t('st_footer')}</p>
        <p>{t('st_generated', { at: formatInZone(period.generated_at, period.timezone) })}</p>
      </footer>
    </div>
  );
}
