// The POS hall as the waiter's phone screens use it (wave U-2; @rizqim/staff api/posOrders.ts): the bootstrap, the menu,
// the floor, one order and the changes a waiter makes. A change checks the order's `version` and takes an
// Idempotency-Key, as the server does; `tickets` records what reached the kitchen.
import type { FakeBackend } from './backend'
import { fail, ok, type FakeRequest, type Reply } from './types'

interface Line {
  id: number
  product_name: string
  variant_name: string | null
  quantity: number
  quantity_label: string
  total_price: string
  modifiers: Array<{ id: number; name: string; quantity: number }>
  note: string | null
  fire_mode: 'now' | 'hold'
  kitchen_status: 'pending' | 'sent' | 'ready' | 'served' | 'void'
  sent_at: string | null
  void_reason: string | null
}

const DISHES = [
  { id: 1, name: 'Choy', variant: 'v-tea', price: 5000, groups: [] as unknown[] },
  {
    id: 2,
    name: 'Shashlik',
    variant: 'v-meat',
    price: 18000,
    groups: [
      {
        id: 1,
        name: 'Sous',
        min_select: 1,
        max_select: 1,
        is_required: true,
        modifiers: [{ uuid: 'mod-hot', name: 'Achchiq', price_delta: '0.00', max_quantity: 1, is_available: true, is_default: false }],
      },
    ],
  },
]

const money = (value: number) => value.toFixed(2)

export class FakeWaiter {
  orders: Array<{ uuid: string; table_id: number; guests: number; version: number; bill_requested_at: string | null; items: Line[] }> = []
  /** The lines the kitchen got, in the order it got them. */
  tickets: string[] = []
  private nextItem = 1
  private seen = new Map<string, Reply>()

  constructor(readonly backend: FakeBackend) {}

  private present(order: FakeWaiter['orders'][number]) {
    const total = money(order.items.filter((line) => line.kitchen_status !== 'void').reduce((sum, line) => sum + Number(line.total_price), 0))
    return {
      uuid: order.uuid,
      short_code: 'W1',
      status: 'new',
      version: order.version,
      hall: { id: 1, name: 'Zal' },
      table: { id: order.table_id, name: 'Stol 5', kind: 'table' },
      table_label: null,
      guests_count: order.guests,
      waiter: { id: this.backend.account.id, name: this.backend.account.name },
      bill_requested_at: order.bill_requested_at,
      total_price: total,
      charges: {
        items_subtotal: total,
        discount: '0.00',
        service_charge_amount: '0.00',
        place_fee_amount: '0.00',
        room_fee_amount: '0.00',
        min_spend_topup_amount: '0.00',
        packaging_amount: '0.00',
        total,
        service_charge_notice: null,
      },
      items: order.items,
    }
  }

  private floor() {
    const orders = this.orders.map((order) => ({
      uuid: order.uuid,
      short_code: 'W1',
      status: 'new',
      version: order.version,
      opened_at: new Date().toISOString(),
      open_minutes: 1,
      overdue: false,
      bill_printed: false,
      bill_requested: order.bill_requested_at !== null,
      guests_count: order.guests,
      waiter: { id: this.backend.account.id, name: this.backend.account.name },
      total_price: this.present(order).total_price,
      items_count: order.items.length,
      unsent_count: order.items.filter((line) => line.kitchen_status === 'pending').length,
      ready_count: order.items.filter((line) => line.kitchen_status === 'ready').length,
    }))
    const table = {
      id: 10,
      name: 'Stol 5',
      kind: 'table',
      seats: 4,
      status: orders.length > 0 ? 'occupied' : 'free',
      service_state: null,
      min_spend: null,
      reservation: null,
      orders,
    }
    return { branch_id: 1, halls: [{ id: 1, name: 'Zal', sort_order: 1, is_active: true, tables: [table] }], untabled_orders: [] }
  }

  private send(line: Line): void {
    line.kitchen_status = 'sent'
    line.sent_at = new Date().toISOString()
    this.tickets.push(line.product_name)
  }

  handle(req: FakeRequest, body: Record<string, unknown> | null): Reply | null {
    const { path, method } = req
    if (method === 'GET' && path === '/v1/pos/bootstrap') {
      const account = this.backend.account
      return ok({
        menu_version: 'm1',
        branch: { id: 1, name: 'Chilonzor' },
        user: { id: account.id, name: account.name, role: account.role, permissions: account.permissions },
        quick_items: [],
      })
    }
    if (method === 'GET' && path === '/v1/pos/catalog') {
      return ok({
        menu_version: 'm1',
        categories: [{ id: 1, name: 'Taomlar', parent_id: null }],
        products: DISHES.map((dish) => ({
          id: dish.id,
          name: dish.name,
          category_id: 1,
          is_available: true,
          unavailable_reason: null,
          weight_mode: null,
          variants: [{ uuid: dish.variant, name: null, price: money(dish.price), unit: 'piece', quantity_step: null, min_quantity: null, is_available: true, unavailable_reason: null }],
          modifier_groups: dish.groups,
        })),
        availability: { batches: [] },
      })
    }
    if (method === 'GET' && path === '/v1/pos/floor') return ok(this.floor())

    if (method === 'POST' && path === '/v1/pos/orders') {
      const order = { uuid: `w-${this.orders.length + 1}`, table_id: Number(body?.table_id), guests: Number(body?.guests_count), version: 1, bill_requested_at: null, items: [] as Line[] }
      this.orders.push(order)
      return { status: 201, body: { success: true, message: 'ok', data: this.present(order) } }
    }

    const match = /^\/v1\/pos\/orders\/([^/]+)(?:\/(.+))?$/.exec(path)
    if (!match) return null
    const order = this.orders.find((candidate) => candidate.uuid === match[1])
    if (!order) return fail(404, 'Buyurtma topilmadi.')
    const action = match[2] ?? ''
    if (method === 'GET' && action === '') return ok(this.present(order))
    if (method === 'GET' && action === 'bills') {
      const total = this.present(order).total_price
      return ok({ order: { total_price: total, billed_amount: '0.00', paid_amount: '0.00', bills_out_of_date: false }, bills: [] })
    }
    if (method !== 'POST') return null
    if (body?.version !== order.version) return fail(409, "Buyurtma boshqa qurilmada o'zgartirildi.", undefined, { reason: 'version_conflict', version: order.version })

    if (action === 'rounds') {
      const items = body.items as Array<{ variant_id: string; quantity: number; modifiers?: string[] }>
      for (const item of items) {
        const dish = DISHES.find((candidate) => candidate.variant === item.variant_id)
        if (!dish) return fail(422, 'Taom topilmadi.')
        const line: Line = {
          id: this.nextItem++,
          product_name: dish.name,
          variant_name: null,
          quantity: item.quantity,
          quantity_label: `${item.quantity} ta`,
          total_price: money(dish.price * item.quantity),
          modifiers: (item.modifiers ?? []).map((_, index) => ({ id: index + 1, name: 'Achchiq', quantity: 1 })),
          note: null,
          fire_mode: body.fire_mode === 'hold' ? 'hold' : 'now',
          kitchen_status: 'pending',
          sent_at: null,
          void_reason: null,
        }
        if (body.send === true) this.send(line)
        order.items.push(line)
      }
    } else if (action === 'send') {
      const ids = body.item_ids as number[] | undefined
      for (const line of order.items) if (line.kitchen_status === 'pending' && (ids ? ids.includes(line.id) : line.fire_mode === 'now')) this.send(line)
    } else if (action === 'request-bill') {
      order.bill_requested_at ??= new Date().toISOString()
    } else if (action === 'guests') {
      order.guests = Number(body.guests_count)
    } else {
      const item = /^items\/(\d+)\/(served|void)$/.exec(action)
      const line = item && order.items.find((candidate) => candidate.id === Number(item[1]))
      if (!item || !line) return fail(404, 'Qator topilmadi.')
      line.kitchen_status = item[2] === 'served' ? 'served' : 'void'
    }
    order.version += 1
    return ok(this.present(order))
  }
}
