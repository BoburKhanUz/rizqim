// Shifts with their X and Z reports of the fake backend (docs/API.md P3-18). The figures are fixed so a test can read them.
import type { FakeBackend } from './backend'
import { fail, ok, type FakeRequest, type Reply } from './types'

export const shiftReport = (uuid: string, expected = '1730000.00') => ({
  shift_uuid: uuid,
  generated_at: '2026-10-21T19:00:00+00:00',
  period: { from: '2026-10-21T04:00:00+00:00', to: '2026-10-21T19:00:00+00:00' },
  sales: { bills: 14, received: '3200000.00', refunded: '50000.00', net: '3150000.00', bills_total: '3200000.00', subtotal: '2900000.00', discount: '100000.00', room_fee: '300000.00', min_spend_topup: '0.00', service_charge: '290000.00', place_fee: '0.00', average_bill: '228571.00' },
  by_tender: [
    { tender: 'cash', count: 8, amount: '1500000.00' },
    { tender: 'card', count: 5, amount: '1200000.00' },
    { tender: 'qr', count: 0, amount: '0.00' },
    { tender: 'prepayment', count: 1, amount: '200000.00' },
    { tender: 'account', count: 1, amount: '300000.00' },
  ],
  cards: [{ card_type: 'uzcard', count: 3, amount: '700000.00' }],
  by_channel: [{ channel: 'pos_hall', orders: 12, amount: '3000000.00' }],
  by_waiter: [{ waiter_id: 9, name: 'Ofitsiant Vali', orders: 12, bills: 12, amount: '3000000.00', service_charge: '270000.00' }],
  discounts: { count: 2, amount: '100000.00' },
  voids: { count: 1, amount: '35000.00' },
  refunds: { count: 1, amount: '50000.00', by_method: [{ method: 'cash', count: 1, amount: '50000.00' }] },
  deposits: { taken: { count: 2, amount: '400000.00', cash: '150000.00' }, applied: { count: 1, amount: '200000.00' }, refunded: { count: 1, amount: '100000.00', cash: '100000.00' } },
  credit: { sales: { count: 1, amount: '300000.00' }, repayments: { count: 1, amount: '80000.00', cash: '80000.00' } },
  cash: { opening: '500000.00', sales: '1500000.00', refunds: '50000.00', cash_in: '100000.00', cash_out: '200000.00', wages: '150000.00', purchases: '300000.00', deposits: '150000.00', deposit_refunds: '100000.00', repayments: '80000.00', expected },
  movements: [{ uuid: 'm1', type: 'purchase', category: 'bazaar', amount: '300000.00', note: "Go'sht", employee: null, user: { id: 5, name: 'Kassir Ali' }, approved_by: null, created_at: '2026-10-21T08:00:00+00:00' }],
})

export interface FakeShift {
  uuid: string
  status: 'open' | 'closed'
  branch_id: number
  device: { uuid: string; name: string } | null
  business_date: string
  opened_at: string
  opened_by: { id: number; name: string } | null
  opening_cash: string
  closed_at: string | null
  closed_by: { id: number; name: string } | null
  expected_cash: string | null
  counted_cash: string | null
  counted_breakdown: Record<string, number> | null
  difference: string | null
  z_number: number | null
  force_closed: boolean
  close_note: string | null
}

const SYNC_ERROR = {
  op_id: '0f7f6a52-0000-4000-8000-000000000001',
  seq: 41,
  type: 'bill.pay',
  type_label: "To'lov olindi",
  status: 'conflict',
  reason: 'payment_unallocated',
  message: "To'lov (45 000 so'm) schyotga yozilmadi: schyot allaqachon to'langan. Menejer tekshirsin.",
  sig_status: 'ok',
  staff_continued: false,
  staff: null,
  device: { uuid: 'dev-1', name: 'Kassa 1' },
  origin_device: null,
  occurred_at: '2026-10-22T12:30:00+05:00',
  received_at: '2026-10-22T13:00:00+05:00',
  applied_at: '2026-10-22T13:00:00+05:00',
  clock_skew_seconds: 0,
  order: { uuid: 'o-17', local_number: 'A-17', short_code: 'B101', table_ref: '5', status: 'served' },
  payload: {},
  refs: {},
  unallocated_payments: [
    { uuid: 'pay-1', tender: 'cash', amount: '45000.00', status: 'paid', allocated: false, bill_uuid: null, shift_uuid: null, late_sync: true, remainder: false, order_uuid: 'o-17', order_status: 'served', order_closed: false },
  ],
  resolved_at: null,
  resolved_by: null,
  resolution: null,
  resolution_note: null,
}

export class FakeShifts {
  /** Delivery stage 1: cash of deliveries staff carried themselves; null: a store without `self_delivery` (no such key) */
  selfDeliveryCash: Array<{ user_id: number; name: string; count: number; amount: string }> | null = null
  shifts: FakeShift[] = [
    {
      uuid: 's0000000-0000-4000-8000-000000000012',
      status: 'closed',
      branch_id: 1,
      device: { uuid: 'dev-1', name: 'Kassa 1' },
      business_date: '2026-10-21',
      opened_at: '2026-10-21T04:00:00+00:00',
      opened_by: { id: 5, name: 'Kassir Ali' },
      opening_cash: '500000.00',
      closed_at: '2026-10-21T19:00:00+00:00',
      closed_by: { id: 5, name: 'Kassir Ali' },
      expected_cash: '1730000.00',
      counted_cash: '1720000.00',
      counted_breakdown: { '100000': 17, '10000': 2 },
      difference: '-10000.00',
      z_number: 12,
      force_closed: false,
      close_note: null,
    },
  ]

  constructor(private readonly backend: FakeBackend) {}

  handle(req: FakeRequest): Reply | null {
    const path = req.path
    let match: RegExpExecArray | null
    // The tills' unsettled sync errors: one payment of a till that is on no bill
    if (req.method === 'GET' && path === '/v1/pos/sync/errors') {
      const errors = !req.query.branch_id || Number(req.query.branch_id) === 1 ? [SYNC_ERROR] : []
      return ok({ errors, meta: { current_page: 1, last_page: 1, per_page: 50, total: errors.length } })
    }
    if (req.method === 'GET' && path === '/v1/pos/shifts') {
      const rows = this.shifts.filter((shift) => (!req.query.status || shift.status === req.query.status) && (!req.query.branch_id || shift.branch_id === Number(req.query.branch_id)))
      return ok(rows)
    }
    if ((match = /^\/v1\/pos\/shifts\/([\w-]+)(\/x-report)?$/.exec(path)) && req.method === 'GET') {
      const shift = this.shifts.find((candidate) => candidate.uuid === match![1])
      if (!shift) return fail(404, 'Smena topilmadi.')
      const report = { ...shiftReport(shift.uuid, shift.expected_cash ?? '900000.00'), ...(this.selfDeliveryCash ? { self_delivery_cash: this.selfDeliveryCash } : {}) }
      if (match[2]) return ok({ shift, report })
      // P6-16: the bank terminal row of the Z (null until a day total is entered)
      return ok({ ...shift, summary: shift.status === 'closed' ? report : null, bank_terminal: this.backend.terminal.reportOf(shift.uuid) })
    }
    return null
  }
}
