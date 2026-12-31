// Entering a stock receipt from photos (/v1/owner/stock/imports) and the stock-in page around it: each branch's open import, read
// when the test says so, and the receipts it becomes. The two pictures are drawn papers: an invoice and a market list.
// Answers as App\Http\Controllers\Api\V1\Management\Stock\StockImportController and App\Domain\StockPhoto\StockImports do: a line
// is made anew for whoever looks at it, from the ingredients, the prices they may know and what was said of its name before.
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
  /** Who started it; not in the answers. */
  author: number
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
  pack_confirmed?: boolean
  stock_quantity?: string
  free?: boolean
}

/** Who asks: without the right to see costs no price but their own paper's. */
interface Viewer {
  id: number
  name: string
  money: boolean
  branchId: number | null
}
const OWNER_SELF: Viewer = { id: 7, name: 'Olim Egamov', money: true, branchId: null }

interface Kept {
  id: number
  name: string
  base_unit: 'kg' | 'l' | 'piece'
  price: number | null
  /** Made by the kitchen itself: it is not received. */
  prepared?: boolean
}

/** What the store said of a printed name the last time. */
interface Remembered {
  ingredient_id: number
  unit: Unit
  pack_each?: string
  pack_unit?: string
  piece_each?: string
  piece_unit?: Unit
}

export const paperPicture = (n: 1 | 2): string => join(__dirname, 'pictures', `paper-${n}.jpg`)

export const LOCKED = "To'lanmagan hisob-faktura sababli yangi sozlamalar yopilgan. To'lov qilinishi bilan darhol ochiladi. Kassa to'lov qabul qilishda davom etadi."
export const TWICE = 'Bu rasm ikki marta tanlangan. Har sahifani bir marta yuboring.'
export const SPENT = "Bugun kirim 40 marta rasmdan kiritildi. Ertaga yana mumkin, hozir kirimni qo'lda yozing."
const CLOSED = "Bu ro'yxat yopilgan: omborga kirim qilingan yoki bekor qilingan."
const NAME_MAX = 120
const USUAL = 0.12
const LABEL: Record<Unit, string> = { kg: 'kg', l: 'l', piece: 'dona', bunch: "bog'lam" }
const baseOf = (unit: Unit) => (unit === 'bunch' ? 'piece' : unit)
const nameKey = (name: string) => name.toLowerCase().replace(/[^\p{L}\p{N}]+/gu, ' ').trim()
/** "95000", "4.8": no zeros at the end. */
const plain = (value: number, places = 6) => String(Number(value.toFixed(places)))

/** 422 as bootstrap/app.php answers it: the message is the first field's own sentence. */
const invalid = (errors: Record<string, string[]>): Reply => {
  const all = Object.values(errors).flat()
  return fail(422, `${all[0]}${all.length > 1 ? ` (va yana ${all.length - 1} ta xato)` : ''}`, errors, { reason: 'validation', errors })
}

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
    unit_price: quantity ? plain(amount / Number(quantity), 2) : null,
    last_price: null,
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
    fakeLine('1-4', 0, "Ko'kat", 17, null, 15000, { ...box(0.535), ask: 'quantity', units: [{ unit: 'kg', label: 'kg', each: '1' }, { unit: 'bunch', label: "bog'lam", each: null }] }),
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
  /** The store room now: a receipt adds to it, and changes what is known of a price. */
  ingredients: Kept[] = INGREDIENTS.map((one) => ({ ...one }))
  /** What was said of a printed name, by its key. */
  private names = new Map<string, Remembered>()
  /** What people without the right to see costs paid themselves: all they may compare with. */
  private paid = new Map<string, number>()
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

  open(branch = 1, by = OWNER_SELF.id): FakeStockImport | null {
    return [...this.imports.values()].find((one) => one.branch_id === branch && one.author === by && one.status !== 'applied' && one.status !== 'discarded') ?? null
  }

  /** An import with `photos` pictures, as if they had just arrived. */
  start(photos = 1, branch = 1, by = OWNER_SELF.id): FakeStockImport {
    const before = this.open(branch, by)
    if (before) this.close(before, 'discarded')
    const one: FakeStockImport = {
      id: ++this.counter,
      status: 'reading',
      branch_id: branch,
      created_at: new Date().toISOString(),
      author: by,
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
  finish(n = 1, reason: 'unreadable' | 'unavailable' | null = null, branch = 1, by = OWNER_SELF.id): void {
    const opened = this.open(branch, by)!
    const photo = opened.photos.find((one) => one.n === n)!
    Object.assign(photo, { status: reason ? 'failed' : 'done', reason, lines: reason ? 0 : this.paper.lines.filter((line) => line.photo === n).length })
    this.settle(opened)
  }

  /** Read and waiting to be checked. */
  ready(branch = 1, by = OWNER_SELF.id): FakeStockImport {
    const opened = this.start(1, branch, by)
    this.finish(1, null, branch, by)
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

  // --- What a line is to the one who looks ---

  private named(name: string): Kept | undefined {
    return this.ingredients.find((one) => nameKey(one.name) === nameKey(name))
  }

  private known(id: number, who: Viewer): number | null {
    return who.money ? (this.ingredients.find((one) => one.id === id)?.price ?? null) : (this.paid.get(`${who.id}:${id}`) ?? null)
  }

  private view(read: FakeStockLine, who: Viewer): FakeStockLine {
    const line = structuredClone(read)
    const said = this.names.get(nameKey(line.printed))
    const kept = said ? this.ingredients.find((one) => one.id === said.ingredient_id) : line.ingredient ? this.ingredients.find((one) => one.id === line.ingredient!.id) : this.named(line.new!.name)
    if (kept && !kept.prepared) Object.assign(line, { ingredient: { id: kept.id, name: kept.name }, new: null })
    const base = line.ingredient ? kept!.base_unit : null
    const known = line.ingredient ? this.known(line.ingredient.id, who) : null

    // The unit: the paper's, and where it says none the one that was chosen the last time
    if (said && line.ask === 'quantity') line.unit = said.unit
    line.unit_label = LABEL[line.unit]
    const greens = line.unit === 'bunch' || line.units.some((one) => one.unit === 'bunch')
    const piece: Unit = greens ? 'bunch' : 'piece'
    const others: Unit[] = base === null ? (greens ? ['bunch', 'kg'] : ['kg', 'l', 'piece']) : base === 'piece' ? [piece, 'kg'] : [base, piece]
    const weight = (unit: Unit) => (said?.piece_unit === unit ? said.piece_each : undefined) ?? line.units.find((one) => one.unit === unit)?.each ?? null
    line.units = [...new Set([line.unit, ...others])].map((unit) => ({ unit, label: LABEL[unit], each: base === null || baseOf(unit) === base ? '1' : weight(unit) }))

    // The pack: what the store said one holds, else what the last price says; with neither it is asked
    const guessed = line.marks.includes('pack_from_price')
    if (line.pack && (guessed || line.ask === 'pack')) {
      const [count, usual] = [Number(line.pack.count), guessed ? line.pack.each : null]
      const held = said?.pack_unit === line.pack.unit ? said.pack_each : undefined
      if (held !== undefined) {
        const differs = usual !== null && known !== null && Math.abs(Number(line.amount) / count / known / Number(held) - 1) > USUAL
        Object.assign(line, { quantity: plain(count * Number(held)), ask: null, marks: differs ? ['pack_differs'] : [], options: differs ? [held, usual!].map((each) => ({ quantity: plain(count * Number(each)), amount: line.amount })) : [] })
        line.pack.each = held
      } else if (guessed && known === null) {
        Object.assign(line, { quantity: null, ask: 'pack', marks: line.marks.filter((mark) => mark !== 'pack_from_price'), options: [] })
        line.pack.each = null
      }
    }

    const own = base === null || baseOf(line.unit) === base
    const each = line.units[0].each
    line.unit_price = line.amount === null || !Number(line.quantity) ? null : plain(Number(line.amount) / Number(line.quantity), 2)
    line.last_price = !who.money || known === null || (!own && each === null) ? null : plain(own ? known : base === 'piece' ? known / Number(each) : known * Number(each), 2)
    return line
  }

  private present({ author, ...opened }: FakeStockImport, who: Viewer) {
    void author
    return { ...opened, sees_money: who.money, lines: opened.lines.map((line) => this.view(line, who)) }
  }

  /** What a sack holds, when somebody said so (StockImports::packSaid). */
  private packSaid(line: AppliedLine, shown: FakeStockLine): string | undefined {
    const [each, sent] = [shown.pack?.each ?? null, line.pack_each]
    if (sent !== undefined && (line.pack_confirmed || each === null || Number(sent) !== Number(each))) return sent
    if (each === null || shown.unit !== line.unit) return undefined
    const is = (quantity: string | null | undefined) => quantity != null && Number(quantity) === Number(line.quantity)
    const guessed = shown.marks.includes('pack_from_price')
    if ((guessed || shown.marks.includes('pack_differs')) && is(shown.options[1]?.quantity)) return plain(Number(line.quantity) / Number(shown.pack!.count))
    return guessed || !is(shown.quantity) ? undefined : each
  }

  /** Takes the lines into stock, as somebody's press does. */
  apply(opened: FakeStockImport, input: Record<string, unknown>, who: Viewer = OWNER_SELF): Reply {
    if (opened.status === 'applied') return ok({ ...opened.result, already: true })
    const lines = (input.lines ?? []) as AppliedLine[]
    const errors: Record<string, string[]> = {}
    if (lines.length === 0) errors.lines = ['Kamida bitta masalliq qoldiring.']
    if (lines.length > opened.lines_max) errors.lines = [`Bitta kirimda ko'pi bilan ${opened.lines_max} ta qator bo'ladi.`]
    const decimal = /^\d{1,9}(\.\d{1,6})?$/
    lines.forEach((line, index) => {
      if (line.new && line.new.name.length > NAME_MAX) errors[`lines.${index}.new.name`] = [`Masalliq nomi ko'pi bilan ${NAME_MAX} belgi bo'lishi mumkin.`]
      if (!decimal.test(line.quantity)) errors[`lines.${index}.quantity`] = ["Miqdor 0 dan katta son bo'lsin (ko'pi bilan 6 xona kasr)."]
      if (line.amount != null && !/^\d{1,12}(\.\d{1,2})?$/.test(line.amount)) errors[`lines.${index}.amount`] = ["Summa so'mda, 0 dan katta son bo'lsin (ko'pi bilan 2 xona kasr)."]
      if (line.pack_each !== undefined && !decimal.test(line.pack_each)) errors[`lines.${index}.pack_each`] = ["Bittasida qancha borligi 0 dan katta son bo'lsin (ko'pi bilan 6 xona kasr)."]
      if (line.stock_quantity !== undefined && !decimal.test(line.stock_quantity)) errors[`lines.${index}.stock_quantity`] = ["Miqdor son bo'lsin (ko'pi bilan 6 xona kasr)."]
    })
    if (Object.keys(errors).length > 0) return invalid(errors)
    if (opened.status === 'discarded') return fail(409, CLOSED, undefined, { reason: 'stock_import_closed' })
    if (opened.status !== 'ready') return fail(409, "Rasmlar hali o'qilmoqda. Tugashini kuting yoki o'qilmayotgan rasmni olib tashlang.", undefined, { reason: 'stock_import_reading' })

    // Line by line; the first refusal is the answer, and nothing was written
    const base: Array<{ line: AppliedLine; shown: FakeStockLine; kept: Kept; isNew: boolean; quantity: number; said: Remembered }> = []
    let id = Math.max(899, ...this.ingredients.map((one) => one.id))
    for (const [index, line] of lines.entries()) {
      const refuse = (field: string, sentence: string) => invalid({ [`lines.${index}.${field}`]: [sentence] })
      const read = opened.lines.find((one) => one.key === line.key)
      if (!read) return refuse('key', "Bu qator rasmda yo'q. Sahifani yangilang.")
      const shown = this.view(read, who)
      const there = line.ingredient_id != null ? this.ingredients.find((one) => one.id === line.ingredient_id) : (this.named(line.new!.name) ?? base.find((one) => nameKey(one.kept.name) === nameKey(line.new!.name))?.kept)
      if (!there && !line.new) return refuse('ingredient_id', 'Masalliq topilmadi.')
      if (there?.prepared) return refuse('new.name', `${there.name}: buni oshxona o'zi tayyorlaydi, kirim qilinmaydi. Boshqa nom yozing yoki boshqa masalliqni tanlang.`)
      const kept = there ?? { id: ++id, name: line.new!.name, base_unit: line.new!.base_unit as Kept['base_unit'], price: null }
      if (line.pack_each !== undefined && Number(line.pack_each) === 0) return refuse('pack_each', "Bittasida qancha borligi 0 dan katta bo'lsin.")

      const own = baseOf(line.unit) === kept.base_unit
      const each = own ? undefined : (line.pack_each ?? shown.units.find((one) => one.unit === line.unit)?.each ?? undefined)
      if (!own && each === undefined) return refuse('pack_each', `1 ${LABEL[line.unit]} qancha kelishini yozing.`)
      if (!line.amount && !line.free && shown.leave_out === 'free') return refuse('amount', "Qog'ozda narxi 0. Summasini yozing yoki tekinga kelgan bo'lsa, shuni belgilang.")
      const quantity = Number((own ? Number(line.quantity) : kept.base_unit === 'piece' ? Number(line.quantity) / Number(each) : Number(line.quantity) * Number(each)).toFixed(6))
      if (quantity === 0) return refuse('quantity', 'Qancha kelganini yozing.')
      // What the person saw is what is booked, or nothing is
      if (line.stock_quantity !== undefined && Math.abs(quantity - Number(line.stock_quantity)) > quantity * 0.005) return refuse('quantity', 'Miqdor ekrandagidan boshqacha chiqdi. Sahifani yangilang.')
      const pack = own && shown.pack ? this.packSaid(line, shown) : undefined
      const said: Remembered = { ingredient_id: kept.id, unit: line.unit, ...(!own && { piece_each: each, piece_unit: line.unit }), ...(pack !== undefined && { pack_each: pack, pack_unit: shown.pack!.unit }) }
      base.push({ line, shown, kept, isNew: !there, quantity, said })
    }

    if (this.sameAs && this.sameAs.uuid !== input.seen_same_as) return fail(409, "Bu qog'oz omborga kirim qilib bo'lingan. Baribir yana kirim qilish kerak bo'lsa, yana bir marta bosing.", undefined, { reason: 'same_paper', same_as: this.sameAs })

    const seen = (input.seen_jumps ?? []) as string[]
    const jumps = base.flatMap(({ line, kept, quantity }) => {
      const [price, before] = [Number(line.amount) / quantity, this.known(kept.id, who)]
      if (!before || !line.amount || seen.includes(line.key) || (price <= before * 3 && price >= before / 3)) return []
      return [{ key: line.key, ingredient_id: kept.id, name: kept.name, ...(who.money && { current_price: before.toFixed(4), new_price: price.toFixed(4) }) }]
    })
    if (jumps.length > 0) return fail(409, `${jumps.map((one) => one.name).join(', ')}: narx odatdagidan keskin farq qilyapti. Miqdor va summani tekshiring; to'g'ri bo'lsa, yana bir marta bosing.`, undefined, { reason: 'price_jump', lines: jumps })

    for (const { line, shown, kept, isNew, quantity, said } of base) {
      if (isNew && !this.ingredients.includes(kept)) this.ingredients.push(kept)
      if (line.amount) {
        kept.price = Number((Number(line.amount) / quantity).toFixed(4))
        this.paid.set(`${who.id}:${kept.id}`, kept.price)
      }
      const before = this.names.get(nameKey(shown.printed))
      this.names.set(nameKey(shown.printed), { ...(before?.ingredient_id === kept.id ? before : {}), ...said })
    }
    const paper = (input.paper ?? {}) as Partial<FakeStockImport['paper']>
    const receipt = receiptOf(`photo-${opened.id}`, opened.branch_id, new Date().toISOString(), [])
    receipt.lines = base.map(({ line, kept, quantity }) => ({ ingredient_id: kept.id, name: kept.name, quantity: String(quantity), base_unit: kept.base_unit, amount: Number(line.amount ?? 0).toFixed(2) }))
    receipt.total_amount = lines.reduce((sum, line) => sum + Number(line.amount ?? 0), 0).toFixed(2)
    Object.assign(receipt, { created_by_name: who.name, document_number: paper.number ?? null, document_date: paper.date ?? null, supplier: paper.supplier ?? null })
    this.receipts.unshift(receipt)
    this.close(opened, 'applied')
    opened.result = { receipt_uuid: receipt.uuid, lines: lines.length, created: base.filter((one) => one.isNew).length, total: receipt.total_amount }
    return ok({ ...opened.result, already: false })
  }

  // So'm only for somebody who may see costs (StockView::presentReceipts)
  private receipt(one: FakeStockPhoto['receipts'][number], { money }: Viewer) {
    if (money) return one
    const { total_amount, lines, ...rest } = one
    void total_amount
    return { ...rest, lines: lines.map(({ ingredient_id, name, quantity, base_unit }) => ({ ingredient_id, name, quantity, base_unit })) }
  }

  handle(req: FakeRequest, body: Record<string, unknown> | null): Reply | null {
    if (!req.path.startsWith('/v1/owner/stock/')) return null
    const { id: me, name, role, permissions, branchId } = this.backend.account
    const who: Viewer = { id: me, name, branchId, money: ['owner', 'manager'].includes(role) && permissions.some((one) => one === 'costs.view' || one === 'costs.manage') }
    const branch = branchId ?? Number(req.query.branch_id ?? 1)
    if (req.path === '/v1/owner/stock/balances') return ok({ sees_money: who.money, balances: this.ingredients.filter((one) => !one.prepared).map(({ id, name, base_unit }) => ({ ingredient_id: id, name, base_unit, archived: false, quantity: '2.000000', last_in_at: null })) }, { meta: { low_count: 0 } })
    if (req.path === '/v1/owner/stock/purchases') return ok({ sees_money: who.money, purchases: who.money ? this.purchases : this.purchases.map((one) => Object.fromEntries(Object.entries(one).filter(([field]) => !field.endsWith('amount')))) })
    if (req.path === '/v1/owner/stock/receipts' && req.method === 'GET') return ok({ sees_money: who.money, receipts: this.receipts.filter((one) => one.branch_id === branch).map((one) => this.receipt(one, who)) })
    const uuid = /^\/v1\/owner\/stock\/receipts\/([^/]+)$/.exec(req.path)?.[1]
    const written = uuid !== undefined && req.method === 'GET' ? this.receipts.find((one) => one.uuid === uuid) : undefined
    if (written) return ok(this.receipt(written, who))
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
      if (photos.length > 4) return invalid({ photos: ["Ko'pi bilan 4 ta rasm yuklash mumkin."] })
      const twice = photos.findIndex((photo, index) => photos.slice(0, index).some((one) => one.size === photo.size))
      if (twice >= 0) return invalid({ [`photos.${twice}`]: [TWICE] })
      const heavy = photos.findIndex((photo) => photo.size > 2 * 1024 * 1024 || photo.type !== 'image/jpeg')
      if (heavy >= 0) return invalid({ [`photos.${heavy}`]: ['Rasm 2 MB dan katta.'] })
      const reply = created(this.present(this.start(photos.length, branchId ?? Number(form.get('branch_id') ?? 1), who.id), who))
      if (req.idempotencyKey) this.keys.set(req.idempotencyKey, reply)
      return reply
    }
    if (req.path === '/v1/owner/stock/imports/open') {
      const mine = this.open(branch, who.id)
      return ok(mine && this.present(mine, who))
    }

    const [, id, rest = ''] = /^\/v1\/owner\/stock\/imports\/(\d+)(\/.*)?$/.exec(req.path) ?? []
    const opened = this.imports.get(Number(id))
    // Another branch's, or a colleague's for somebody who may not see costs: as if it were not there
    if (!opened || (branchId !== null && branchId !== opened.branch_id) || (!who.money && opened.author !== who.id)) return fail(404, "Ro'yxat topilmadi.")
    const closed = () => fail(409, CLOSED, undefined, { reason: 'stock_import_closed' })
    if (rest === '' && req.method === 'GET') return ok(this.present(opened, who))
    if (rest === '' && req.method === 'DELETE') {
      if (opened.author !== who.id) return fail(403, "Bu ro'yxatni boshqa xodim boshlagan, uni faqat o'zi bekor qila oladi.", undefined, { reason: 'stock_import_not_yours' })
      if (opened.status === 'applied') return closed()
      this.close(opened, 'discarded')
      return ok(this.present(opened, who))
    }
    if (rest === '/apply' && req.method === 'POST') {
      this.meanwhile?.()
      this.meanwhile = null
      const reply = this.apply(opened, body ?? {}, who)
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
      return ok(this.present(opened, who))
    }
    if (opened.photos.length === 1) return fail(409, 'Bu oxirgi rasm. Uni boshqasiga almashtiring yoki hammasini bekor qiling.', undefined, { reason: 'stock_import_last_photo' })
    opened.photos = opened.photos.filter((one) => one !== photo)
    this.settle(opened)
    return ok(this.present(opened, who))
  }
}
