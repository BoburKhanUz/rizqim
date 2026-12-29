'use client';

import type { ReactNode } from 'react';
import { Card, formatMoney, formatNumber, toAmount, type Language } from '@rizqim/ui';
import { readLateRefundItems } from '@rizqim/staff';
import { isMessageKey, type Translate } from '@/i18n';
import { useI18n } from '../I18nProvider';
import { OpeningCheckLine } from '../shifts/OpeningCheckLine';
import { readDayExtras, type DayApart, type DayDrawer, type DayReport } from './dayApi';
import { formatDay, lateRefundLabel } from './format';
import { DataTable, Td, Th } from './ui';

// +8% / −3% / 0%; "—" when there is nothing to compare with (the server's null)
export function formatPercent(percent: number | null | undefined): string {
  if (percent === null || percent === undefined) return '—';
  if (percent > 0) return `+${percent}%`;
  if (percent < 0) return `−${Math.abs(percent)}%`;
  return '0%';
}

const tenderLabel = (t: Translate, tender: string) => (isMessageKey(`dr_tender_${tender}`) ? t(`dr_tender_${tender}` as 'dr_tender_cash') : tender);
const positive = (value: string | null | undefined) => toAmount(value) > 0;

function Stat({ label, value, note, tone }: { label: string; value: string; note?: ReactNode; tone?: 'brand' }) {
  return (
    <Card className="flex flex-col gap-1">
      <p className="text-footnote font-bold text-fg-muted">{label}</p>
      <p className={tone === 'brand' ? 'text-display font-extrabold text-brand' : 'text-display font-extrabold text-fg'}>{value}</p>
      {note && <p className="text-caption text-fg-muted">{note}</p>}
    </Card>
  );
}

function Block({ title, children }: { title: string; children: ReactNode }) {
  return (
    <Card className="flex flex-col gap-2" role="region" aria-label={title}>
      <h3 className="text-headline font-bold text-fg">{title}</h3>
      {children}
    </Card>
  );
}

function Row({ label, value }: { label: ReactNode; value: ReactNode }) {
  return (
    <li className="flex items-baseline justify-between gap-3 border-t border-line py-1.5 first:border-t-0">
      <span className="min-w-0 text-body text-fg">{label}</span>
      <span className="shrink-0 text-body font-medium text-fg tabular-nums">{value}</span>
    </li>
  );
}

// The drawer's lines (wave L): opening + in − out = the expected cash, for a person with a pencil
const DRAWER_LINES = [
  ['sales', '+', 'shift_cashSales'],
  ['repayments', '+', 'shift_cashRepayments'],
  ['deposits', '+', 'shift_cashDeposits'],
  ['vouchers', '+', 'shift_cashVouchers'],
  ['banquets', '+', 'shift_cashBanquets'],
  ['tips', '+', 'shift_cashTips'],
  ['couriers_in', '+', 'shift_cashFromCouriers'],
  ['cash_in', '+', 'shift_cashIn'],
  ['count_over', '+', 'dr_countOver'],
  ['between_in', '+', 'dr_betweenIn'],
  ['refunds', '−', 'shift_cashRefunds'],
  ['deposit_refunds', '−', 'shift_cashDepositRefunds'],
  ['banquet_refunds', '−', 'shift_cashBanquetRefunds'],
  ['tip_payouts', '−', 'shift_cashTipPayouts'],
  ['expenses', '−', 'shift_cashExpenses'],
  ['couriers_out', '−', 'shift_cashToCouriers'],
  ['owner', '−', 'shift_cashToOwner'],
  ['collection', '−', 'shift_cashCollected'],
  ['count_short', '−', 'dr_countShort'],
  ['between_out', '−', 'dr_betweenOut'],
] as const satisfies readonly (readonly [keyof DayDrawer, '+' | '−', string])[];

// The day as the server counted it (GET /owner/reports/day): the same figures the Telegram report carries
export function DayReportCard({ report, language }: { report: DayReport; language: Language }) {
  const { t } = useI18n();
  const money = (value: string) => formatMoney(value, language);
  const count = (value: number) => formatNumber(value, language);
  const { sales, compare } = report;
  const openBranches = report.branches.filter((branch) => branch.open_shifts > 0);
  const hasTill = report.shifts.length > 0;
  const { drawer, tills, repayments, depositsTaken, depositsRefunded } = readDayExtras(report);
  const apart = (line: DayApart) => `${t('dr_countAmount', { n: count(line.count), amount: money(line.amount) })} (${t('dr_ofWhichCash', { amount: money(line.cash) })})`;
  const opening = (() => {
    if (tills === null) return report.shifts.length > 1 ? t('dr_drawerOpening', { n: count(report.shifts.length) }) : t('shift_cashOpening');
    const handedOn = report.shifts.length > tills;
    if (tills > 1) return t(handedOn ? 'dr_drawerOpeningFirst' : 'dr_drawerOpeningTills', { n: count(tills) });
    return t(handedOn ? 'dr_drawerOpeningDay' : 'shift_cashOpening');
  })();
  // What the money was spent on: the owner's money, the collection and the couriers' are lines of their own
  const otherOut = drawer ? String(toAmount(drawer.expenses) - toAmount(report.cash.purchases) - toAmount(report.cash.wages)) : report.cash.cash_out;
  // Review L (LH 4): refunds of bills sold in an earlier, closed shift; absent on an older server
  const lateLine = (report.refunds as { late?: { count: number; amount: string } }).late;
  const late = lateLine && lateLine.count > 0 ? lateLine : null;
  const cashParts = [
    positive(report.cash.purchases) && t('dr_cashPurchases', { amount: money(report.cash.purchases) }),
    positive(otherOut) && t('dr_cashOutOther', { amount: money(otherOut) }),
    positive(report.cash.wages) && t('dr_cashWages', { amount: money(report.cash.wages) }),
  ].filter(Boolean);

  return (
    <div className="flex flex-col gap-4" data-testid="day-report">
      <div>
        <h2 className="text-headline font-bold text-fg">{t('dr_dayTitle', { date: formatDay(report.business_date, language) })}</h2>
        <p className="text-footnote text-fg-muted">
          {report.store.name} · {t('dr_dayZone', { zone: report.timezone })}
        </p>
      </div>

      {!report.final && (
        <p role="status" className="rounded-control bg-warning-soft px-3 py-2.5 text-footnote font-bold text-warning-soft-fg">
          {openBranches.length > 0 ? t('dr_openShift', { names: openBranches.map((branch) => branch.name).join(', ') }) : t('dr_openShiftAny')}
        </p>
      )}

      {!hasTill && positive(report.grand_total) === false && report.online.orders === 0 ? (
        <p className="text-body text-fg-muted">{t('dr_dayEmpty')}</p>
      ) : (
        <>
          <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 2xl:grid-cols-4">
            <Stat label={t('dr_revenue')} value={money(sales.received)} tone="brand" note={positive(sales.refunded) ? t('dr_revenueNet', { net: money(sales.net) }) : undefined} />
            <Stat label={t('dr_bills')} value={count(sales.bills)} />
            <Stat label={t('dr_average')} value={money(sales.average_bill)} />
            <Stat label={t('dr_grand')} value={money(report.grand_total)} note={report.online.orders > 0 ? t('dr_onlineNote', { orders: count(report.online.orders), amount: money(report.online.revenue) }) : undefined} />
          </div>

          <div className="grid grid-cols-1 gap-4 xl:grid-cols-2">
            <Block title={t('dr_compare')}>
              <ul>
                <Row label={t('dr_vsYesterday')} value={`${formatPercent(compare.previous_day.percent)} · ${formatDay(compare.previous_day.date, language)} · ${money(compare.previous_day.received)}`} />
                <Row label={t('dr_vsWeek')} value={`${formatPercent(compare.previous_week.percent)} · ${formatDay(compare.previous_week.date, language)} · ${money(compare.previous_week.received)}`} />
              </ul>
            </Block>

            <Block title={t('dr_tenders')}>
              <ul>
                {report.by_tender.filter((row) => positive(row.amount)).map((row) => (
                  <Row key={row.tender} label={tenderLabel(t, row.tender)} value={t('dr_countAmount', { n: count(row.count), amount: money(row.amount) })} />
                ))}
              </ul>
            </Block>

            <Block title={t('dr_online')}>
              <ul>
                <Row label={t('dr_onlineNote', { orders: count(report.online.orders), amount: money(report.online.revenue) })} value="" />
                {report.unassigned_payments.count > 0 && <Row label={t('dr_unassigned', { n: count(report.unassigned_payments.count), amount: money(report.unassigned_payments.amount) })} value="" />}
              </ul>
            </Block>

            <Block title={t('dr_refunds')}>
              <ul>
                <Row label={t('dr_refunds')} value={t('dr_countAmount', { n: count(report.refunds.count), amount: money(report.refunds.amount) })} />
                {report.refunds.by_method.filter((row) => row.count > 0).map((row) => (
                  <Row key={row.method} label={<span className="text-fg-muted">{tenderLabel(t, row.method)}</span>} value={t('dr_countAmount', { n: count(row.count), amount: money(row.amount) })} />
                ))}
                {late && <Row label={t('dr_refundsEarlier')} value={t('dr_countAmount', { n: count(late.count), amount: money(late.amount) })} />}
                {readLateRefundItems(late).map((item, index) => (
                  <Row key={index} label={<span className="text-fg-muted">{lateRefundLabel(item, language)}</span>} value={money(item.amount)} />
                ))}
              </ul>
            </Block>

            <Block title={t('dr_discounts')}>
              <ul>
                <Row label={t('dr_discounts')} value={t('dr_countAmount', { n: count(report.discounts.count), amount: money(report.discounts.amount) })} />
                {report.discounts.offline.count > 0 && <Row label={<span className="text-fg-muted">{t('dr_discountsOffline', { n: count(report.discounts.offline.count), amount: money(report.discounts.offline.amount) })}</span>} value="" />}
                <Row label={t('dr_voids')} value={t('dr_countAmount', { n: count(report.voids.count), amount: money(report.voids.amount) })} />
              </ul>
            </Block>

            {(repayments || depositsTaken || depositsRefunded) && (
              <Block title={t('dr_apart')}>
                <ul>
                  {repayments && <Row label={t('dr_repaid')} value={apart(repayments)} />}
                  {depositsTaken && <Row label={t('dr_depTaken')} value={apart(depositsTaken)} />}
                  {depositsRefunded && <Row label={t('dr_depRefunded')} value={apart(depositsRefunded)} />}
                </ul>
              </Block>
            )}

            {/* An older server sends no drawer: the cash out alone, as before */}
            {drawer ? (
              <Block title={t('dr_drawer')}>
                <ul>
                  <Row label={opening} value={money(drawer.opening)} />
                  {DRAWER_LINES.filter(([key]) => positive(drawer[key])).map(([key, sign, label]) => (
                    <Row
                      key={key}
                      label={
                        <>
                          {t(label)}
                          {key === 'expenses' && cashParts.length > 0 && <span className="block text-caption text-fg-muted">{cashParts.join(' · ')}</span>}
                        </>
                      }
                      value={`${sign} ${money(drawer[key])}`}
                    />
                  ))}
                  <Row label={<b>{t('shift_cashExpected')}</b>} value={<b>{money(drawer.expected)}</b>} />
                </ul>
                {report.shifts.map((shift) => (
                  <OpeningCheckLine key={shift.uuid} shift={shift} till={report.shifts.length > 1 ? (shift.device_name ?? shift.branch_name ?? undefined) : undefined} />
                ))}
              </Block>
            ) : (
              <Block title={t('dr_cashOut')}>
                <ul>
                  <Row label={t('dr_cashOut')} value={money(report.cash.total)} />
                  {cashParts.map((part, index) => (
                    <Row key={index} label={<span className="text-fg-muted">{part}</span>} value="" />
                  ))}
                </ul>
              </Block>
            )}
          </div>

          {report.top_products.length > 0 && (
            <Card>
              <DataTable caption={t('dr_topDishes')}>
                <thead>
                  <tr>
                    <Th>{t('dr_colDish')}</Th>
                    <Th numeric>{t('dr_colQty')}</Th>
                    <Th numeric>{t('dr_colRevenue')}</Th>
                  </tr>
                </thead>
                <tbody>
                  {report.top_products.map((row) => (
                    <tr key={row.name}>
                      <Td>{row.name}</Td>
                      <Td numeric>{formatNumber(row.quantity, language)}</Td>
                      <Td numeric>{money(row.revenue)}</Td>
                    </tr>
                  ))}
                </tbody>
              </DataTable>
            </Card>
          )}

          <div className="grid grid-cols-1 gap-4 xl:grid-cols-2">
            {report.branches.length > 0 && (
              <Block title={t('dr_branches')}>
                <ul>
                  {report.branches.map((branch) => (
                    <Row
                      key={branch.branch_id}
                      label={
                        <>
                          {branch.name} <span className="text-fg-muted">· {t('dr_branchRow', { bills: count(branch.bills) })}</span>
                          {branch.open_shifts > 0 && <span className="text-warning-soft-fg"> · {t('dr_branchOpen')}</span>}
                        </>
                      }
                      value={money(branch.received)}
                    />
                  ))}
                </ul>
              </Block>
            )}
            {(report.shifts.length > 0 || report.by_waiter.length > 0) && (
              <Block title={t('dr_staff')}>
                <ul>
                  {report.shifts.map((shift) => (
                    <Row key={shift.uuid} label={t('dr_staffTill', { name: `${shift.opened_by ?? t('dr_unknown')} (${shift.device_name ?? shift.branch_name ?? '—'})` })} value={money(shift.received)} />
                  ))}
                  {report.by_waiter.map((waiter) => (
                    <Row
                      key={waiter.waiter_id ?? 'none'}
                      label={t('dr_staffWaiter', { name: waiter.name ?? t('dr_unknown') })}
                      value={positive(waiter.service_charge) ? `${money(waiter.amount)} · ${t('dr_staffService', { amount: money(waiter.service_charge) })}` : money(waiter.amount)}
                    />
                  ))}
                </ul>
              </Block>
            )}
          </div>
        </>
      )}
    </div>
  );
}
