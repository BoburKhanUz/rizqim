// T4: the customer and funnel statistics of the owner (customers, cohorts, funnel, menu conversion, their files) and the
// campaign report of Marketing. Fixed figures, shaped like the OpenAPI answers; `collecting` switches the whole area off
// the way production is until the privacy policy 1.1 (every answer is then empty, never an error).
import type { FakeBackend } from './backend'
import { fail, ok, type FakeRequest, type Reply } from './types'

const PERIOD = (query: Record<string, string>) => ({ from: query.from ?? '2026-11-22', to: query.to ?? '2026-12-21', days: 30, timezone: 'Asia/Tashkent', basis: 'created_at' })
const WEEKS = (query: Record<string, string>) => ({ from: query.from ?? '2026-11-23', to: query.to ?? '2026-12-20', weeks: 4, timezone: 'Asia/Tashkent' })

export const FAKE_CAMPAIGN = {
  id: 11,
  code: 'r1_ABC11',
  name: 'Instagram bahor',
  channel: 'instagram',
  channel_label: 'Instagram',
  starts_at: null,
  ends_at: null,
  is_active: true,
  status: 'active',
  status_label: 'Faol',
  links: { miniapp: 'https://t.me/rizqim_bot/app?startapp=r1_ABC11', bot: null },
  counts: { signups: 9, customers_ordered: 4, orders: 6, revenue: '300000.00' },
  created_at: '2026-12-01T10:00:00+05:00',
}

export class FakeCustomerStats {
  /** Analytics switched off platform-wide: every answer is empty with collecting false. */
  collecting = true
  /** Refuse the T4 reads with this 403 reason (a branch-bound caller / a PIN session). */
  refuseWith: string | null = null

  constructor(private readonly backend: FakeBackend) {
    void this.backend
  }

  private customers(query: Record<string, string>): Reply {
    const on = this.collecting
    return ok({
      period: PERIOD(query),
      branch_id: query.branch_id ? Number(query.branch_id) : null,
      collecting: on,
      computed_at: on ? '2026-12-21T00:40:00+05:00' : null,
      summary: on
        ? { active: 40, new: 15, returning: 25, repeat_rate: '62.5', delivered_orders: 90, frequency: '2.25', revenue: '4500000.00', new_revenue: '1000000.00', returning_revenue: '3000000.00', partially_refunded: '0.00' }
        : { active: 0, new: 0, returning: 0, repeat_rate: null, delivered_orders: 0, frequency: null, revenue: '0.00', new_revenue: '0.00', returning_revenue: '0.00', partially_refunded: '0.00' },
      anonymous: { orders: on ? 5 : 0, revenue: on ? '500000.00' : '0.00' },
      months: on ? [{ month: '2026-12', new: 15, returning: 25, active: 40, returned_30d: null, complete: false }] : [],
      histogram: [
        { bucket: '1', customers: on ? 20 : 0 },
        { bucket: '2', customers: on ? 10 : 0 },
        { bucket: '3-4', customers: on ? 7 : 0 },
        { bucket: '5-9', customers: on ? 3 : 0 },
        { bucket: '10+', customers: 0 },
      ],
      top: query.branch_id ? null : on ? [{ key: 'c0123456789a', name: 'Aziz R.', phone: '+998 90 *** ** 67', orders: 12, revenue: '900000.00', last_order_on: '2026-12-20' }] : [],
    })
  }

  private cohorts(query: Record<string, string>): Reply {
    const months = Number(query.months ?? 12)
    const pad = (head: (string | null)[]) => Array.from({ length: months }, (_, index) => head[index] ?? null)
    return ok({
      timezone: 'Asia/Tashkent',
      months,
      collecting: this.collecting,
      computed_at: this.collecting ? '2026-12-21T00:40:00+05:00' : null,
      basis: 'created_at',
      cohorts: this.collecting
        ? [{ cohort: '2026-11', customers: 10, retention: pad(['100.0', '40.0']), orders: pad([]).map((_, i) => (i < 2 ? 10 - i * 5 : null)), revenue: pad(['500000.00', '200000.00']), ltv: pad(['50000.00', '70000.00']) }]
        : [],
    })
  }

  private funnel(query: Record<string, string>): Reply {
    const on = this.collecting
    const hidden = (week_start: string, reason: string) => ({ week_start, shown: false, reason, sessions: null, add_to_cart_sessions: null, checkout_sessions: null, order_sessions: null, confirmed_sessions: null, delivered_sessions: null, orders_without_session: null })
    return ok({
      period: WEEKS(query),
      collecting: on,
      data_since: on ? '2026-11-23' : null,
      min_group: 5,
      suppressed_weeks: on ? 2 : 0,
      steps: on
        ? [
            { step: 'store_view', sessions: 200, of_previous: null, of_first: '100.0' },
            { step: 'add_to_cart', sessions: 100, of_previous: '50.0', of_first: '50.0' },
            { step: 'checkout_start', sessions: 50, of_previous: '50.0', of_first: '25.0' },
          ]
        : [],
      weeks: on
        ? [
            { week_start: '2026-11-23', shown: true, reason: null, sessions: 200, add_to_cart_sessions: 100, checkout_sessions: 50, order_sessions: 30, confirmed_sessions: 28, delivered_sessions: 25, orders_without_session: 3 },
            hidden('2026-11-30', 'below_minimum'),
            hidden('2026-12-14', 'not_finished'),
          ]
        : [],
    })
  }

  private menu(query: Record<string, string>): Reply {
    return ok({
      period: WEEKS(query),
      collecting: this.collecting,
      data_since: this.collecting ? '2026-11-23' : null,
      min_group: 5,
      suppressed_weeks: this.collecting ? 2 : 0,
      products: this.collecting ? [{ product_id: 1, name: 'Lavash', view_sessions: 80, add_to_cart_sessions: 40, ordered_quantity: 33, cart_rate: '50.0' }] : [],
    })
  }

  private campaignReport(query: Record<string, string>, id: number): Reply {
    if (id !== FAKE_CAMPAIGN.id) return fail(404, 'Kampaniya topilmadi.')
    const on = this.collecting
    return ok({
      campaign: { id, code: FAKE_CAMPAIGN.code, name: FAKE_CAMPAIGN.name },
      period: PERIOD(query),
      collecting: on,
      totals: on ? { visits: 120, signups: 9, customers_ordered: 4, orders: 6, revenue: '300000.00' } : { visits: 0, signups: 0, customers_ordered: 0, orders: 0, revenue: '0.00' },
      series: on
        ? [
            { date: '2026-12-20', visits: 50, signups: 4, orders: 2, revenue: '100000.00' },
            { date: '2026-12-21', visits: 70, signups: 5, orders: 4, revenue: '200000.00' },
          ]
        : [],
    })
  }

  private file(query: Record<string, string>): Reply | null {
    const names: Record<string, string> = { customers: 'metric,value\nactive,40', cohorts: 'cohort,customers\n2026-11,10', funnel: 'week,sessions\n2026-11-23,200', menu_conversion: 'product,views\nLavash,80' }
    const body = names[query.report ?? '']
    if (body === undefined) return null
    return { status: 200, body: null, raw: `﻿${body}\n`, headers: { 'Content-Type': 'text/csv; charset=UTF-8', 'Content-Disposition': `attachment; filename="${query.report}.csv"` } }
  }

  handle(req: FakeRequest): Reply | null {
    if (req.method !== 'GET') return null
    const t4 = ['/v1/owner/reports/customers', '/v1/owner/reports/cohorts', '/v1/owner/reports/funnel', '/v1/owner/reports/menu-conversion']
    const campaign = /^\/v1\/owner\/marketing\/campaigns\/(\d+)\/report$/.exec(req.path)
    const isExport = req.path === '/v1/owner/reports/export' && ['customers', 'cohorts', 'funnel', 'menu_conversion'].includes(req.query.report ?? '')
    if ((t4.includes(req.path) || campaign || isExport) && this.refuseWith) return fail(403, 'Ruxsat yo‘q.', undefined, { reason: this.refuseWith })
    switch (req.path) {
      case '/v1/owner/reports/customers':
        return this.customers(req.query)
      case '/v1/owner/reports/cohorts':
        return this.cohorts(req.query)
      case '/v1/owner/reports/funnel':
        return this.funnel(req.query)
      case '/v1/owner/reports/menu-conversion':
        return this.menu(req.query)
      case '/v1/owner/reports/export':
        return this.file(req.query)
      case '/v1/owner/marketing/link':
        return ok({ links: { miniapp: 'https://t.me/rizqim_bot/app?startapp=s_abc', bot: null }, counts: FAKE_CAMPAIGN.counts, totals: FAKE_CAMPAIGN.counts, collecting: this.collecting })
      case '/v1/owner/marketing/campaigns':
        return ok({ data: [FAKE_CAMPAIGN], limit: 20, total_limit: 200, collecting: this.collecting })
      case '/v1/owner/marketing/link/qr':
        return { status: 200, body: null, raw: '<svg xmlns="http://www.w3.org/2000/svg" width="8" height="8"/>', headers: { 'Content-Type': 'image/svg+xml' } }
    }
    return campaign ? this.campaignReport(req.query, Number(campaign[1])) : null
  }
}
