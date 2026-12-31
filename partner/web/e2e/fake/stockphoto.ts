// Entering a stock receipt from photos (/v1/owner/stock/imports) and the stock-in page around it: each branch's open import, read
// when the test says so, and the receipts it becomes. The two pictures are drawn papers: an invoice and a market list.
// Answers as App\Http\Controllers\Api\V1\Management\Stock\StockImportController does.
import { readFileSync } from 'node:fs'
import { join } from 'node:path'
import type { FakeBackend } from './backend'
import { created, fail, ok, type FakeRequest, type Reply } from './types'

type Unit = 'kg' | 'l' | 'piece' | 'bunch'

export interface FakeStockLine {
  key: string
  photo: number
  box: { x: number; y: number; w: number; h: number } | null
  printed: string
  printed_pack: string | null
  ingredient: { id: number; name: string } | null
  new: { name: string; base_unit: 'kg' | 'l' | 'piece'; unit: Unit } | null
  quantity: string | null
  unit: Unit
  unit_label: string
  units: Array<{ unit: Unit; label: string; each: string | null }>
  amount: string | null
  unit_price: string | null
  last_price: string | null
  marks: string[]
  options: Array<{ quantity: string | null; amount: string | null }>
  ask: 'quantity' | 'pack' | null
  pack: { count: string; unit: string; label: string; each: string | null } | null
  leave_out: 'return' | 'nothing' | 'free' | null
}

export interface FakeStockImport {
  id: number
  status: 'reading' | 'ready' | 'failed' | 'applied' | 'discarded'
  branch_id: number
  created_at: string
  sees_money: boolean
  photos: Array<{ n: number; status: 'reading' | 'done' | 'failed'; reason: 'unreadable' | 'unavailable' | null; lines: number; width: number; height: number }>
  paper: { number: string | null; date: string | null; supplier: string | null; total: string | null }
  total: string
  same_as: { uuid: string; received_at: string; created_by: string | null } | null
  lines: FakeStockLine[]
  lines_max: number
  lines_cut: number
  result: { receipt_uuid: string; lines: number; created: number; total: string } | null
}

interface AppliedLine {
  key: string
  ingredient_id?: number
  new?: { name: string; base_unit: string; unit: Unit }
  quantity: string
  unit: Unit
  amount: string | null
  pack_each?: string
  stock_quantity?: string
  free?: boolean
}

export const paperPicture = (n: 1 | 2): string => join(__dirname, 'pictures', `paper-${n}.jpg`)

export const LOCKED = "To'lanmagan hisob-faktura sababli yangi sozlamalar yopilgan. To'lov qilinishi bilan darhol ochiladi. Kassa to'lov qabul qilishda davom etadi."
export const TWICE = 'Bu rasm ikki marta tanlangan. Har sahifani bir marta yuboring.'
export const SPENT = "Bugun rasm o'qish chegarasiga yetdi. Ertaga yana o'qish mumkin."
const LABEL: Record<Unit, string> = { kg: 'kg', l: 'l', piece: 'dona', bunch: "bog'lam" }

/** The store room of the drawings: name, unit and the last price of one unit. */
export const INGREDIENTS = [
  { id: 11, name: "Go'sht (mol, suyaksiz)", base_unit: 'kg', price: 95000 },
  { id: 12, name: 'Guruch (lazer)', base_unit: 'kg', price: 18000 },
  { id: 13, name: "O'simlik yog'i", base_unit: 'l', price: 17000 },
  { id: 14, name: 'Piyoz', base_unit: 'kg', price: 3900 },
  { id: 15, name: 'Sabzi', base_unit: 'kg', price: 5000 },
  { id: 16, name: 'Un (oliy nav)', base_unit: 'kg', price: 6100 },
  { id: 17, name: "Ko'kat", base_unit: 'kg', price: null },
  { id: 18, name: 'Pomidor', base_unit: 'kg', price: 16000 },
  { id: 19, name: 'Tuz', base_unit: 'kg', price: 3000 },
] as const

export const fakeLine = (key: string, y: number, printed: string, of: number | string, quantity: string | null, amount: number, part: Partial<FakeStockLine> = {}): FakeStockLine => {
  const known = typeof of === 'number' ? INGREDIENTS.find((one) => one.id === of)! : null
  const unit: Unit = known?.base_unit ?? 'kg'
  return {
    key,
    photo: Number(key.split('-')[0]),
    box: { x: 0.085, y, w: 0.83, h: 0.064 },
    printed,
    printed_pack: null,
    ingredient: known && { id: known.id, name: known.name },
    new: known ? null : { name: String(of), base_unit: 'kg', unit: 'kg' },
    quantity,
    unit,
    unit_label: LABEL[unit],
    units: [{ unit, label: LABEL[unit], each: '1' }],
    amount: amount.toFixed(2),
    unit_price: quantity ? String(amount / Number(quantity)) : null,
    last_price: known?.price == null ? null : String(known.price),
    marks: [],
    options: [],
    ask: null,
    pack: null,
    leave_out: null,
    ...part,
  }
}

const INVOICE = {
  paper: { number: '418', date: '2026-12-30', supplier: 'OOO «Namuna Savdo»', total: '3434000.00' },
  lines: [
    fakeLine('1-1', 0.295, 'Говядина б/к', 11, '15', 1530000),
    fakeLine('1-2', 0.351, 'Рис лазер', 12, '50', 900000, { printed_pack: '2 × 25 кг', pack: { count: '2', unit: 'sack', label: 'qop', each: '25' } }),
    fakeLine('1-3', 0.407, 'Масло подсолн.', 13, '20', 340000, { printed_pack: '4 × 5 л', pack: { count: '4', unit: 'piece', label: 'dona', each: '5' } }),
    fakeLine('1-4', 0.463, 'Лук репчатый', 14, '28', 112000, { marks: ['corrected'], options: [{ quantity: '28', amount: '112000.00' }, { quantity: '30', amount: '120000.00' }] }),
    fakeLine('1-5', 0.519, 'Морковь', 15, '20', 100000),
    fakeLine('1-6', 0.575, 'Томатная паста', 'Tomat pastasi', '4.8', 144000, { printed_pack: '6 × 0,8 кг', pack: { count: '6', unit: 'piece', label: 'dona', each: '0.8' } }),
    fakeLine('1-7', 0.631, 'Мука в/с', 16, '50', 300000, { printed_pack: '1 мешок', marks: ['pack_from_price'], options: [{ quantity: '50', amount: '300000.00' }, { quantity: '25', amount: '300000.00' }], pack: { count: '1', unit: 'sack', label: 'qop', each: '50' } }),
  ],
}

const box = (y: number) => ({ box: { x: 0.2, y, w: 0.68, h: 0.085 } })
const MARKET = {
  paper: { number: null, date: '2026-12-30', supplier: null, total: '911000.00' },
  lines: [
    fakeLine('1-1', 0, "Go'sht", 11, '8', 760000, box(0.22)),
    fakeLine('1-2', 0, 'Sabzi', 15, '10', 50000, box(0.325)),
    fakeLine('1-3', 0, 'Pomidor', 18, '5', 80000, box(0.43)),
    fakeLine('1-4', 0, "Ko'kat", 17, null, 15000, { ...box(0.535), ask: 'quantity', unit: 'bunch', unit_label: "bog'lam", units: [{ unit: 'bunch', label: "bog'lam", each: null }, { unit: 'kg', label: 'kg', each: '1' }] }),
    fakeLine('1-5', 0, 'Tuz', 19, '2', 6000, box(0.64)),
  ],
}

const receiptOf = (uuid: string, branch: number, at: string, lines: Array<[number, string, number]>) => ({
  uuid,
  branch_id: branch,
  received_at: at,
  created_by_name: 'Aziz Karimov',
  note: null as string | null,
  document_number: null as string | null,
  document_date: null as string | null,
  supplier: null as string | null,
  total_amount: lines.reduce((sum, [, , amount]) => sum + amount, 0).toFixed(2),
  cash_movement_uuid: null as string | null,
  voided_at: null as string | null,
  void_reason: null as string | null,
  lines: lines.map(([id, quantity, amount]) => {
    const one = INGREDIENTS.find((candidate) => candidate.id === id)!
    return { ingredient_id: id, name: one.name as string, quantity, base_unit: one.base_unit as string, amount: amount.toFixed(2) }
  }),
})

export class FakeStockPhoto {
  /** `features.stock_photo` of the store: off as in every store until a test switches it on. */
  on = false
  /** What is on the paper of the next import (a test may put its own lines here). */
  paper: { paper: FakeStockImport['paper']; lines: FakeStockLine[] } = structuredClone(INVOICE)
  /** The picture every photo turns out to be: the invoice or the market list. */
  picture: 1 | 2 = 1
  sameAs: FakeStockImport['same_as'] = null
  /** Every import there was, by id. */
  imports = new Map<number, FakeStockImport>()
  receipts = [
    receiptOf('r-3', 1, '2026-12-29T04:12:00Z', [[11, '8', 760000], [12, '20', 360000], [15, '10', 50000], [14, '20', 78000], [19, '12', 36000]]),
    receiptOf('r-2', 1, '2026-12-27T03:40:00Z', [[11, '25', 2375000], [13, '20', 340000], [18, '12', 195000]]),
    receiptOf('r-1', 1, '2026-12-26T05:05:00Z', [[12, '20', 360000], [15, '20', 100000]]),
  ]
  purchases: Array<Record<string, unknown>> = []
  /** Uploads one person may still send this minute; then 429 without a reason. */
  uploadsLeft = 10
  /** Whether the day's readings are used up: 429 `stock_photo_limit`. */
  spent = false
  /** An unpaid subscription: no photo is taken; what was read may still be entered. */
  locked = false
  /** The answers of this many requests to apply are lost on the way, though the server did its work. */
  loseAnswers = 0
  /** Runs once, right before the next request to apply is looked at: what somebody else did on the way. */
  meanwhile: (() => void) | null = null
  private counter = 40
  private keys = new Map<string, Reply>()

  constructor(private readonly backend: FakeBackend) {}

  market(): void {
    this.paper = structuredClone(MARKET)
    this.picture = 2
  }

  open(branch = 1): FakeStockImport | null {
    return [...this.imports.values()].find((one) => one.branch_id === branch && one.status !== 'applied' && one.status !== 'discarded') ?? null
  }

  /** An import with `photos` pictures, as if they had just arrived. */
  start(photos = 1, branch = 1): FakeStockImport {
    const before = this.open(branch)
    if (before) this.close(before, 'discarded')
    const one: FakeStockImport = {
      id: ++this.counter,
      status: 'reading',
      branch_id: branch,
      created_at: new Date().toISOString(),
      sees_money: true,
      photos: Array.from({ length: photos }, (_, index) => ({ n: index + 1, status: 'reading', reason: null, lines: 0, width: 900, height: this.picture === 1 ? 1000 : 760 })),
      paper: { number: null, date: null, supplier: null, total: null },
      total: '0.00',
      same_as: null,
      lines: [],
      lines_max: 100,
      lines_cut: 0,
      result: null,
    }
    this.imports.set(one.id, one)
    return one
  }

  /** Photo `n` was read, or could not be. */
  finish(n = 1, reason: 'unreadable' | 'unavailable' | null = null, branch = 1): void {
    const opened = this.open(branch)!
    const photo = opened.photos.find((one) => one.n === n)!
    Object.assign(photo, { status: reason ? 'failed' : 'done', reason, lines: reason ? 0 : this.paper.lines.filter((line) => line.photo === n).length })
    this.settle(opened)
  }

  /** Read and waiting to be checked. */
  ready(branch = 1): FakeStockImport {
    const opened = this.start(1, branch)
    this.finish(1, null, branch)
    return opened
  }

  private settle(opened: FakeStockImport): void {
    const done = opened.photos.filter((one) => one.status === 'done').map((one) => one.n)
    opened.lines = this.paper.lines.filter((line) => done.includes(line.photo))
    opened.total = opened.lines.reduce((sum, line) => sum + (line.leave_out ? 0 : Number(line.amount ?? 0)), 0).toFixed(2)
    if (done.length > 0) Object.assign(opened, { paper: this.paper.paper, same_as: this.sameAs })
    opened.status = opened.photos.some((one) => one.status === 'reading') ? 'reading' : done.length > 0 ? 'ready' : 'failed'
  }

  // A closed import has nothing to look at any more
  private close(opened: FakeStockImport, status: 'applied' | 'discarded'): void {
    Object.assign(opened, { status, lines: [], total: '0.00' })
  }

  /** Takes the lines into stock, as somebody's press does. */
  apply(opened: FakeStockImport, input: Record<string, unknown>): Reply {
    if (opened.status === 'applied') return ok({ ...opened.result, already: true })
    if (opened.status === 'discarded') return fail(409, 'Bu kirim bekor qilingan.', undefined, { reason: 'stock_import_closed' })
    const lines = (input.lines ?? []) as AppliedLine[]
    const errors: Record<string, string[]> = {}
    if (lines.length === 0) errors.lines = ['Kamida bitta masalliq qoldiring.']
    if (lines.length > opened.lines_max) errors.lines = [`Bir kirimda ko'pi bilan ${opened.lines_max} ta qator bo'ladi.`]
    lines.forEach((line, index) => {
      if (!opened.lines.some((one) => one.key === line.key)) errors[`lines.${index}.key`] = ["Bu qator ro'yxatda yo'q. Sahifani yangilang."]
      if (!/^\d{1,9}(\.\d{1,6})?$/.test(line.quantity) || Number(line.quantity) === 0) errors[`lines.${index}.quantity`] = ["Miqdor 0 dan katta son bo'lsin (ko'pi bilan 6 xona kasr)."]
      if (line.amount !== null && line.amount !== undefined && !/^\d{1,12}(\.\d{1,2})?$/.test(line.amount)) errors[`lines.${index}.amount`] = ["Summa so'mda, 0 dan katta son bo'lsin (ko'pi bilan 2 xona kasr)."]
      if (!line.amount && !line.free && opened.lines.find((one) => one.key === line.key)?.leave_out === 'free') errors[`lines.${index}.amount`] = ["Qog'ozda narxi 0. Summasini yozing yoki tekinga kelgan bo'lsa, shuni belgilang."]
      if (line.new && /[<>]/.test(line.new.name)) errors[`lines.${index}.new.name`] = ["Masalliq nomida < va > belgilari bo'lmasin."]
      const kept = INGREDIENTS.find((one) => one.id === line.ingredient_id)?.base_unit
      if (kept && line.unit !== kept && !line.pack_each) errors[`lines.${index}.pack_each`] = ["Bittasida qancha borligi 0 dan katta son bo'lsin (ko'pi bilan 6 xona kasr)."]
    })
    if (Object.keys(errors).length > 0) return fail(422, 'The given data was invalid.', errors)
    if (opened.status !== 'ready') return fail(409, "Rasmlar hali o'qilmoqda.", undefined, { reason: 'stock_import_reading' })

    if (this.sameAs && this.sameAs.uuid !== input.seen_same_as) return fail(409, "Bu qog'oz omborga kirim qilib bo'lingan.", undefined, { reason: 'same_paper', same_as: this.sameAs })

    const base = lines.map((line) => {
      const known = INGREDIENTS.find((one) => one.id === line.ingredient_id)
      const own = !known || known.base_unit === line.unit
      return { line, name: known?.name ?? line.new!.name, known, quantity: own ? Number(line.quantity) : Number(line.quantity) * Number(line.pack_each) }
    })
    // What the person saw is what is booked, or nothing is
    const other = base.findIndex(({ line, quantity }) => line.stock_quantity !== undefined && Math.abs(quantity - Number(line.stock_quantity)) > quantity * 0.005)
    if (other >= 0) return fail(422, 'Miqdor ekrandagidan boshqacha chiqdi. Sahifani yangilang.', { [`lines.${other}.quantity`]: ['Miqdor ekrandagidan boshqacha chiqdi. Sahifani yangilang.'] })
    const seen = (input.seen_jumps ?? []) as string[]
    const jumps = base.flatMap(({ line, name, known, quantity }) => {
      const price = Number(line.amount) / quantity
      if (!known?.price || !line.amount || seen.includes(line.key) || (price <= known.price * 3 && price >= known.price / 3)) return []
      return [{ key: line.key, ingredient_id: known.id, name, current_price: String(known.price), new_price: String(price) }]
    })
    if (jumps.length > 0) return fail(409, 'Narx odatdagidan keskin farq qilyapti.', undefined, { reason: 'price_jump', lines: jumps })

    const paper = (input.paper ?? {}) as Partial<FakeStockImport['paper']>
    const receipt = receiptOf(`photo-${opened.id}`, opened.branch_id, new Date().toISOString(), [])
    receipt.lines = base.map(({ line, name, known, quantity }) => ({ ingredient_id: known?.id ?? 900, name, quantity: String(quantity), base_unit: known?.base_unit ?? line.new!.base_unit, amount: Number(line.amount ?? 0).toFixed(2) }))
    receipt.total_amount = lines.reduce((sum, line) => sum + Number(line.amount ?? 0), 0).toFixed(2)
    Object.assign(receipt, { document_number: paper.number ?? null, document_date: paper.date ?? null, supplier: paper.supplier ?? null })
    this.receipts.unshift(receipt)
    this.close(opened, 'applied')
    opened.result = { receipt_uuid: receipt.uuid, lines: lines.length, created: lines.filter((line) => line.new).length, total: receipt.total_amount }
    return ok({ ...opened.result, already: false })
  }

  handle(req: FakeRequest, body: Record<string, unknown> | null): Reply | null {
    if (!req.path.startsWith('/v1/owner/stock/')) return null
    const branch = Number(req.query.branch_id ?? 1)
    if (req.path === '/v1/owner/stock/balances') return ok({ balances: INGREDIENTS.map(({ id, name, base_unit }) => ({ ingredient_id: id, name, base_unit, archived: false, quantity: '2.000000', last_in_at: null })) }, { meta: { low_count: 0 } })
    if (req.path === '/v1/owner/stock/purchases') return ok({ sees_money: true, purchases: this.purchases })
    if (req.path === '/v1/owner/stock/receipts' && req.method === 'GET') return ok({ sees_money: true, receipts: this.receipts.filter((one) => one.branch_id === branch) })
    const uuid = /^\/v1\/owner\/stock\/receipts\/([^/]+)$/.exec(req.path)?.[1]
    const written = uuid !== undefined && req.method === 'GET' ? this.receipts.find((one) => one.uuid === uuid) : undefined
    if (written) return ok(written)
    if (!req.path.startsWith('/v1/owner/stock/imports')) return null
    if (!this.on) return fail(403, 'Kirimni rasmdan kiritish yoqilmagan.', undefined, { reason: 'stock_photo_off' })
    const form = req.body instanceof FormData ? req.body : null

    if (req.method === 'POST' && form && this.locked) return fail(403, LOCKED, undefined, { reason: 'subscription_locked', locked_since: '2026-11-19T00:00:00+05:00' })
    // Looked at before the pictures
    if (req.method === 'POST' && form && this.uploadsLeft-- <= 0) return fail(429, 'Too Many Attempts.')
    if (req.method === 'POST' && form && this.spent) return fail(429, SPENT, undefined, { reason: 'stock_photo_limit' })

    if (req.path === '/v1/owner/stock/imports' && req.method === 'POST' && form) {
      const known = req.idempotencyKey ? this.keys.get(req.idempotencyKey) : undefined
      if (known) return known
      const photos = form.getAll('photos[]') as File[]
      if (photos.length > 4) return fail(422, 'The given data was invalid.', { photos: ["Ko'pi bilan 4 ta rasm yuklash mumkin."] })
      const twice = photos.findIndex((photo, index) => photos.slice(0, index).some((one) => one.size === photo.size))
      if (twice >= 0) return fail(422, TWICE, { [`photos.${twice}`]: [TWICE] })
      const heavy = photos.findIndex((photo) => photo.size > 2 * 1024 * 1024 || photo.type !== 'image/jpeg')
      if (heavy >= 0) return fail(422, 'The given data was invalid.', { [`photos.${heavy}`]: ['Rasm 2 MB dan katta.'] })
      const reply = created(this.start(photos.length, Number(form.get('branch_id') ?? 1)))
      if (req.idempotencyKey) this.keys.set(req.idempotencyKey, reply)
      return reply
    }
    if (req.path === '/v1/owner/stock/imports/open') return ok(this.open(branch))

    const [, id, rest = ''] = /^\/v1\/owner\/stock\/imports\/(\d+)(\/.*)?$/.exec(req.path) ?? []
    const opened = this.imports.get(Number(id))
    if (!opened) return fail(404, "Ro'yxat topilmadi.")
    const closed = () => fail(409, 'Bu kirim omborga yozilgan.', undefined, { reason: 'stock_import_closed' })
    if (rest === '' && req.method === 'GET') return ok(opened)
    if (rest === '' && req.method === 'DELETE') {
      if (opened.status === 'applied') return closed()
      this.close(opened, 'discarded')
      return ok(opened)
    }
    if (rest === '/apply' && req.method === 'POST') {
      this.meanwhile?.()
      this.meanwhile = null
      const reply = this.apply(opened, body ?? {})
      if (this.loseAnswers === 0) return reply
      this.loseAnswers--
      return fail(502, 'Bad gateway')
    }
    const n = Number(/^\/photos\/(\d+)$/.exec(rest)?.[1])
    const photo = opened.photos.find((one) => one.n === n)
    if (!photo) return fail(404, 'Rasm topilmadi.')
    if (req.method === 'GET') {
      if (opened.status === 'discarded') return fail(404, 'Rasm topilmadi.')
      return { status: 200, body: null, headers: { 'Content-Type': 'image/jpeg', 'Cache-Control': 'private' }, raw: readFileSync(paperPicture(this.picture)) }
    }
    if (opened.status === 'applied' || opened.status === 'discarded') return closed()
    if (req.method === 'POST' && form) {
      Object.assign(photo, { status: 'reading', reason: null, lines: 0 })
      this.settle(opened)
      return ok(opened)
    }
    if (opened.photos.length === 1) return fail(409, 'Bu oxirgi rasm.', undefined, { reason: 'stock_import_last_photo' })
    opened.photos = opened.photos.filter((one) => one !== photo)
    this.settle(opened)
    return ok(opened)
  }
}
