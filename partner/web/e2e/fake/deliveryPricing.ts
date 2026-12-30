// How the store prices its deliveries, in the fake backend (GET/PUT /owner/delivery-pricing, GET .../table;
// DeliveryPricingController). Off as in every store until a test switches it on: 403 `delivery_by_distance_off`.
import type { FakeBackend } from './backend'
import { fail, ok, type FakeRequest, type Reply } from './types'

type Mode = 'single' | 'zones' | 'distance'
interface Numbers {
  base_fee: number
  included_km: number
  per_km_fee: number
  max_fee: number
  free_delivery_from: number | null
}

const FOUR = ['base_fee', 'included_km', 'per_km_fee', 'max_fee'] as const
const DETOUR = 1.3
const money = (value: number) => value.toFixed(2)

export class FakeDeliveryPricing {
  on = false
  chosen: Mode | null = null
  tariffs = new Map<number, Numbers & { version: number }>()

  constructor(private readonly backend: FakeBackend) {}

  private get mode(): Mode {
    if (this.chosen === 'single' || (this.chosen === 'distance' && this.tariffs.size > 0)) return this.chosen
    return this.backend.zones.zones.some((zone) => zone.active) ? 'zones' : 'single'
  }

  // DistanceFee: rounded once, at the end, to 500 so'm, and never above the highest price
  private table(numbers: Numbers, radiusKm: number | null) {
    return [1, 3, 5, 10].map((km) => ({
      km,
      fee: money(Math.min(numbers.max_fee, Math.round((numbers.base_fee + numbers.per_km_fee * Math.max(0, km - numbers.included_km)) / 500) * 500)),
      reachable: radiusKm === null ? null : km <= Math.round(radiusKm * DETOUR * 10) / 10,
    }))
  }

  private present() {
    const first = this.tariffs.size > 0 ? Math.min(...this.tariffs.keys()) : null
    return {
      mode: this.mode,
      chosen: this.chosen,
      min_order_amount: money(Number(this.backend.storeSettings.store.min_order_amount)),
      branches: this.backend.team.branches.map((branch) => {
        const from = this.tariffs.has(branch.id) ? branch.id : first
        const tariff = from === null ? undefined : this.tariffs.get(from)
        return {
          id: branch.id,
          name: branch.name,
          works: branch.is_active && branch.status !== 'inactive',
          has_point: branch.latitude !== null && branch.longitude !== null,
          radius_km: Number(branch.radius_km),
          tariff: tariff
            ? {
                base_fee: money(tariff.base_fee),
                included_km: tariff.included_km.toFixed(1),
                per_km_fee: money(tariff.per_km_fee),
                max_fee: money(tariff.max_fee),
                free_delivery_from: tariff.free_delivery_from === null ? null : money(tariff.free_delivery_from),
                version: tariff.version,
                own: from === branch.id,
                branch_id: from,
                saved_at: new Date().toISOString(),
              }
            : null,
          table: tariff ? this.table(tariff, Number(branch.radius_km)) : null,
        }
      }),
    }
  }

  private refusal(input: Record<string, unknown>, prefix = ''): Record<string, string[]> | null {
    const wrong = FOUR.find((field) => typeof input[field] !== 'number' || Number.isNaN(input[field]))
    if (wrong) return { [prefix + wrong]: ['Son kiriting.'] }
    if (Number(input.base_fee) % 500 !== 0) return { [`${prefix}base_fee`]: ["Boshlang'ich narx 500 so'mga karrali bo'lishi kerak (masalan 8000 yoki 8500)."] }
    if (Number(input.max_fee) % 500 !== 0) return { [`${prefix}max_fee`]: ["Eng ko'p haq 500 so'mga karrali bo'lishi kerak (masalan 8000 yoki 8500)."] }
    if (Number(input.max_fee) < Number(input.base_fee)) return { [`${prefix}max_fee`]: ["Eng ko'p haq boshlang'ich narxdan kam bo'lmasin."] }
    return null
  }

  handle(req: FakeRequest, body: Record<string, unknown> | null): Reply | null {
    if (!req.path.startsWith('/v1/owner/delivery-pricing')) return null
    if (!this.on) return fail(403, "Bu bo'lim hozircha o'chiq.", undefined, { reason: 'delivery_by_distance_off' })
    if (req.method === 'GET' && req.path === '/v1/owner/delivery-pricing') return ok(this.present())
    if (req.method === 'GET' && req.path === '/v1/owner/delivery-pricing/table') {
      const numbers = Object.fromEntries(FOUR.map((field) => [field, Number(req.query[field])])) as unknown as Numbers
      const errors = this.refusal({ ...numbers })
      if (errors) return fail(422, 'The given data was invalid.', errors)
      const branch = this.backend.team.branches.find((one) => one.id === Number(req.query.branch_id))
      return ok(this.table(numbers, branch ? Number(branch.radius_km) : null))
    }
    if (req.method === 'PUT' && req.path === '/v1/owner/delivery-pricing') {
      const rows = (body?.branches ?? []) as Array<Numbers & { branch_id: number }>
      for (const [index, row] of rows.entries()) {
        const errors = this.refusal({ ...row }, `branches.${index}.`)
        if (errors) return fail(422, 'The given data was invalid.', errors)
      }
      const mode = (body?.mode ?? null) as Mode | null
      if (mode === 'distance' && rows.length === 0 && this.tariffs.size === 0) return fail(422, "Avval km bo'yicha narxni kiriting.", undefined, { reason: 'tariff_required' })
      // DistanceTariffs::keepOthers: a branch follows the one it goes by; one that would now go by another branch keeps its numbers as its own
      const before = new Map(this.tariffs)
      const from = Math.min(...before.keys())
      const source = before.get(from) ?? null
      for (const { branch_id, ...numbers } of rows) {
        const last = this.tariffs.get(branch_id)
        this.tariffs.set(branch_id, { ...numbers, free_delivery_from: numbers.free_delivery_from === undefined ? ((last ?? source)?.free_delivery_from ?? null) : numbers.free_delivery_from, version: (last?.version ?? 0) + 1 })
      }
      if (source !== null && Math.min(...this.tariffs.keys()) !== from) {
        for (const branch of this.backend.team.branches) if (!this.tariffs.has(branch.id)) this.tariffs.set(branch.id, { ...source, version: 1 })
      }
      if (mode !== null) this.chosen = mode
      return ok(this.present())
    }
    return null
  }
}
