// The fake of Yetkazish (PHASE8 2D): /admin/delivery/*, shaped like AdminDelivery*Controller answer. The rules the screens depend on
// are here: reads need delivery.view, couriers and zones couriers.manage, payouts payouts.approve; every write a step-up; one list
// a week, its maker does not approve it, a courier is marked as paid once. Money is counted in tiyin. Off (as FLEET_ENABLED is by
// default) until a test sets `enabled`.
import { fail, ok, validation, type FakeRequest, type Reply } from './types'

interface Person {
  id: number
  name: string
}
interface Courier extends Person {
  phone: string
  state: 'new' | 'approved' | 'blocked'
  zoneId: number | null
  onShift: boolean
  reason: string | null
}
interface Zone {
  id: number
  name: string
  is_open: boolean
  center_lat: number | null
  center_lng: number | null
  radius_m: number | null
  geometry: unknown
  tariffs: Array<Record<string, unknown>>
}
interface Entry {
  courierId: number
  tiyin: number
  day: string
  payoutId: number | null
}
interface Payout {
  id: number
  courierId: number
  tiyin: number
  deliveries: number
  paid: { at: string; by: Person; way: string; ref: string } | null
}
interface List {
  id: number
  state: 'pending' | 'approved' | 'rejected'
  by: Person
  decided: { by: Person; at: string; reason: string | null } | null
  payouts: Payout[]
  createdAt: string
}

const SEE_PAY = ['admin.finance.view', 'admin.payouts.approve']
const COURIER_LABEL = { new: 'Yangi', approved: 'Ishlayapti', blocked: 'Bloklangan' }
const LIST_LABEL = { pending: 'Tasdiq kutmoqda', approved: 'Tasdiqlangan', rejected: 'Rad etilgan' }
const money = (tiyin: number) => (tiyin / 100).toFixed(2)
const sum = (rows: Array<{ tiyin: number }>) => rows.reduce((total, row) => total + row.tiyin, 0)

// The week before this one, Monday to Sunday, by the clock of Tashkent
export function lastWeek(): { from: string; to: string } {
  const today = new Date(`${new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Tashkent' }).format(new Date())}T00:00:00Z`)
  const monday = new Date(today.getTime() - (((today.getUTCDay() + 6) % 7) + 7) * 86_400_000)
  return { from: monday.toISOString().slice(0, 10), to: new Date(monday.getTime() + 6 * 86_400_000).toISOString().slice(0, 10) }
}

export class FakeDelivery {
  enabled = false
  couriers: Courier[] = []
  zones: Zone[] = []
  entries: Entry[] = []
  lists: List[] = []
  counts = { orders: 0, courier: 0, restaurant: 0, searching: 0 }
  private nextId = 40

  /** A delivery of last week, carried by the courier: their share of its fee, in so'm */
  deliver(courierId: number, som: number): void {
    this.entries.push({ courierId, tiyin: Math.round(som * 100), day: lastWeek().to, payoutId: null })
  }

  addCourier(input: Partial<Courier> & { name: string; phone: string }): Courier {
    const courier: Courier = { id: ++this.nextId, state: 'new', zoneId: null, onShift: false, reason: null, ...input }
    this.couriers.push(courier)
    return courier
  }

  /** What `/auth/me` says is open */
  get access(): 'all' | 'payouts' | undefined {
    return this.enabled ? 'all' : this.entries.length > 0 ? 'payouts' : undefined
  }

  route(req: FakeRequest, path: string, body: Record<string, unknown>, can: (permission: string) => boolean, needsRecent: () => Reply | null, member: Person): Reply | null {
    if (path === '/exports/delivery/payouts') {
      if (!can('admin.export') || !this.seesPay(can)) return fail(403, "Bu amal uchun ruxsatingiz yo'q.")
      return { status: 200, raw: Buffer.from([80, 75, 3, 4, 20, 0]), headers: { 'Content-Type': 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'Content-Disposition': 'attachment; filename=rizqim-kuryer-tolovlari.xlsx', 'X-Export-Rows': '1', 'X-Export-Truncated': '0' } }
    }
    if (!path.startsWith('/delivery/')) return null
    const payouts = path.startsWith('/delivery/payouts')
    if (!this.enabled && !(payouts && this.entries.length > 0)) return fail(404, 'Topilmadi.')
    const write = req.method !== 'GET'
    const needed = payouts ? (write ? ['admin.payouts.approve'] : SEE_PAY) : [write ? 'admin.couriers.manage' : 'admin.delivery.view']
    if (!needed.some(can)) return fail(403, "Bu amal uchun ruxsatingiz yo'q.")
    const recent = write ? needsRecent() : null
    if (recent) return recent
    const [, , section, id, action] = path.split('/')
    if (section === 'today') return ok(this.today())
    if (section === 'couriers') return this.courier(req, body, id ? Number(id) : null, action, this.seesPay(can))
    if (section === 'zones') return this.zone(req, body, id ? Number(id) : null, action)
    return this.payout(req, body, id ? Number(id) : null, action, member)
  }

  /** What others are paid is for who sees the finances */
  private seesPay(can: (permission: string) => boolean): boolean {
    return SEE_PAY.some(can)
  }

  private today() {
    return {
      couriers: this.couriers.filter((courier) => courier.onShift).map((courier) => ({ id: courier.id, name: courier.name, zone: this.zones.find((zone) => zone.id === courier.zoneId)?.name ?? null, since: new Date().toISOString(), state: 'free', state_label: "Bo'sh" })),
      deliveries: [],
      counts: this.counts,
      reasons: [],
    }
  }

  // --- Couriers

  private row(courier: Courier, pay: boolean) {
    const zone = this.zones.find((one) => one.id === courier.zoneId)
    return {
      id: courier.id, name: courier.name, phone: courier.phone, state: courier.state, state_label: COURIER_LABEL[courier.state], zone: zone ? { id: zone.id, name: zone.name } : null, on_shift: courier.onShift, finishing: false, account_blocked: false,
      unpaid: pay ? money(sum(this.entries.filter((entry) => entry.courierId === courier.id && !this.isPaid(entry)))) : null, created_at: '2026-10-20T09:00:00+05:00',
    }
  }

  private isPaid(entry: Entry): boolean {
    return this.lists.some((list) => list.state === 'approved' && list.payouts.some((payout) => payout.id === entry.payoutId && payout.paid !== null))
  }

  private card(courier: Courier, pay: boolean, from = lastWeek().from, to = lastWeek().to): Reply {
    const mine = this.entries.filter((entry) => entry.courierId === courier.id && entry.day >= from && entry.day <= to)
    const paid = mine.filter((entry) => this.isPaid(entry))
    return ok({
      ...this.row(courier, pay), block_reason: courier.reason,
      earnings: { from, to, total: pay ? money(sum(mine)) : null, paid: pay ? money(sum(paid)) : null, unpaid: pay ? money(sum(mine) - sum(paid)) : null, deliveries: mine.length },
    })
  }

  private courier(req: FakeRequest, body: Record<string, unknown>, id: number | null, action: string | undefined, pay: boolean): Reply {
    const phone = body.phone === undefined ? undefined : `+${String(body.phone).replace(/\D/g, '')}`
    if (phone !== undefined && !/^\+998\d{9}$/.test(phone)) return validation('phone', "Telefon raqamini to'liq yozing.")
    if (phone !== undefined && this.couriers.some((courier) => courier.phone === phone && courier.id !== id)) return fail(409, 'Bu raqamli kuryer bor.', { reason: 'courier_exists' })
    if (id === null) {
      if (req.method === 'POST') return this.card(this.addCourier({ name: String(body.name), phone: phone! }), pay)
      const q = (req.query.q ?? '').toLowerCase()
      if (q.length === 1) return validation('q', "Kamida 2 ta belgi yozing.")
      const found = this.couriers.filter((courier) => (!req.query.state || courier.state === req.query.state) && (courier.name.toLowerCase().includes(q) || courier.phone.includes(q)))
      const count = (state: Courier['state']) => this.couriers.filter((courier) => courier.state === state).length
      return ok({ data: found.map((courier) => this.row(courier, pay)), next_cursor: null, counts: { new: count('new'), approved: count('approved'), blocked: count('blocked') } })
    }
    const courier = this.couriers.find((one) => one.id === id)
    if (!courier) return fail(404, 'Kuryer topilmadi.', { reason: 'not_found' })
    if (req.method === 'PUT' && action === undefined) Object.assign(courier, { name: String(body.name), phone: phone ?? courier.phone })
    if (action === 'approve') Object.assign(courier, { state: 'approved', reason: null })
    if (action === 'block') Object.assign(courier, { state: 'blocked', reason: String(body.reason), onShift: false })
    if (action === 'zone') courier.zoneId = body.zone_id === null ? null : Number(body.zone_id)
    return this.card(courier, pay, req.query.from, req.query.to)
  }

  // --- Zones

  private zone(req: FakeRequest, body: Record<string, unknown>, id: number | null, action: string | undefined): Reply {
    if (req.method !== 'GET') {
      const shape = { name: String(body.name), geometry: body.geometry ?? null, center_lat: (body.center_lat as number) ?? null, center_lng: (body.center_lng as number) ?? null, radius_m: (body.radius_m as number) ?? null }
      if (id === null) this.zones.push({ id: ++this.nextId, is_open: false, tariffs: [], ...shape })
      else {
        const zone = this.zones.find((one) => one.id === id)
        if (!zone) return fail(404, 'Hudud topilmadi.', { reason: 'not_found' })
        if (action === 'open') zone.is_open = Boolean(body.is_open)
        else if (action === 'tariff') {
          zone.tariffs.unshift({
            version: zone.tariffs.length + 1, base_fee: money(Number(body.base_fee) * 100), included_km: Number(body.included_km).toFixed(1), per_km_fee: money(Number(body.per_km_fee) * 100), max_fee: money(Number(body.max_fee) * 100),
            busy_factor: Number(body.busy_factor).toFixed(2), busy_hours: body.busy_hours, courier_share: Number(body.courier_share).toFixed(2), created_at: new Date().toISOString(),
          })
        } else Object.assign(zone, shape)
      }
    }
    // The real server counts which zones it lies over
    return ok({ ...(req.method !== 'GET' && action === undefined ? { overlaps: [] } : {}), zones: this.zones.map((zone) => ({ ...zone, couriers: this.couriers.filter((courier) => courier.zoneId === zone.id && courier.state === 'approved').length })) })
  }

  // --- Payouts

  private free(): Map<number, Entry[]> {
    const byCourier = new Map<number, Entry[]>()
    for (const entry of this.entries) if (entry.payoutId === null) byCourier.set(entry.courierId, [...(byCourier.get(entry.courierId) ?? []), entry])
    for (const [id, rows] of byCourier) if (sum(rows) <= 0) byCourier.delete(id)
    return byCourier
  }

  private listRow(list: List) {
    const { from, to } = lastWeek()
    const paid = list.payouts.filter((payout) => payout.paid !== null)
    return {
      id: list.id, period_from: from, period_to: to, state: list.state, state_label: LIST_LABEL[list.state], couriers: list.payouts.length, paid_couriers: paid.length,
      amount: money(sum(list.payouts)), paid_amount: money(sum(paid)), created_by: list.by, created_at: list.createdAt,
    }
  }

  private listCard(list: List, member: Person): Reply {
    const approved = list.state === 'approved'
    const rejected = list.state === 'rejected'
    return ok({
      ...this.listRow(list),
      approved_by: approved ? list.decided!.by : null, approved_at: approved ? list.decided!.at : null, rejected_by: rejected ? list.decided!.by : null, reject_reason: rejected ? list.decided!.reason : null,
      can_approve: list.state === 'pending' && list.by.id !== member.id,
      payouts: list.payouts.map((payout) => ({
        courier: { id: payout.courierId, name: this.couriers.find((courier) => courier.id === payout.courierId)!.name }, amount: money(payout.tiyin), deliveries: payout.deliveries, failed_trips: 0,
        paid_at: payout.paid?.at ?? null, paid_by: payout.paid?.by ?? null, paid_way: payout.paid?.way ?? null, paid_ref: payout.paid?.ref ?? null,
      })),
    })
  }

  private payout(req: FakeRequest, body: Record<string, unknown>, id: number | null, action: string | undefined, member: Person): Reply {
    const made = this.lists.some((list) => list.state !== 'rejected')
    if (id === null && req.method === 'GET') {
      const { from, to } = lastWeek()
      const free = [...this.free().values()]
      return ok({ next: { period_from: from, period_to: to, couriers: free.length, amount: money(free.reduce((total, rows) => total + sum(rows), 0)), made }, data: [...this.lists].reverse().map((list) => this.listRow(list)), next_cursor: null })
    }
    if (id === null) {
      if (made) return fail(409, "Bu hafta uchun ro'yxat tuzilgan.", { reason: 'list_exists' })
      const list: List = { id: ++this.nextId, state: 'pending', by: member, decided: null, payouts: [], createdAt: new Date().toISOString() }
      for (const [courierId, rows] of this.free()) {
        const payout: Payout = { id: ++this.nextId, courierId, tiyin: sum(rows), deliveries: rows.length, paid: null }
        rows.forEach((row) => (row.payoutId = payout.id))
        list.payouts.push(payout)
      }
      this.lists.push(list)
      return this.listCard(list, member)
    }
    const list = this.lists.find((one) => one.id === id)
    if (!list) return fail(404, "Ro'yxat topilmadi.", { reason: 'not_found' })
    if (action === 'approve') {
      if (list.by.id === member.id) return fail(403, "Ro'yxatni tuzgan odam tasdiqlay olmaydi.", { reason: 'four_eyes' })
      Object.assign(list, { state: 'approved', decided: { by: member, at: new Date().toISOString(), reason: null } })
    }
    if (action === 'reject') {
      Object.assign(list, { state: 'rejected', decided: { by: member, at: new Date().toISOString(), reason: String(body.reason) } })
      for (const entry of this.entries) if (list.payouts.some((payout) => payout.id === entry.payoutId)) entry.payoutId = null
    }
    if (action === 'paid') {
      const payout = list.payouts.find((one) => one.courierId === body.courier_id)!
      if (list.state !== 'approved') return fail(409, "Avval ro'yxatni tasdiqlash kerak.", { reason: 'not_approved' })
      if (payout.paid) return fail(409, "Bu kuryerga to'langan deb belgilangan.", { reason: 'already_paid' })
      payout.paid = { at: new Date().toISOString(), by: member, way: String(body.way), ref: String(body.ref) }
    }
    return this.listCard(list, member)
  }
}
