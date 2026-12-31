// Entering a menu from photos (/v1/owner/menu-imports): the store's one open import, read when the test says so, and put on the
// fake menu. The pictures are a drawn menu of a made-up choyxona; whatever is uploaded, these are what it 'photographed'.
import { readFileSync } from 'node:fs'
import { join } from 'node:path'
import type { FakeBackend } from './backend'
import { created, fail, ok, type FakeRequest, type Reply } from './types'

export interface FakeImportVariant {
  name: string | null
  unit: 'piece' | 'kg'
  price: number | null
  reason: 'unreadable' | 'corrected' | 'zeros' | null
  options: number[]
}

export interface FakeImportItem {
  key: string
  photo: number
  box: { x: number; y: number; w: number; h: number } | null
  name: string
  heading: string
  category_id: number | null
  variants: FakeImportVariant[]
  existing: { product_id: number; variant_id: number | null; price: number | null } | null
}

export interface FakeImport {
  id: number
  status: 'reading' | 'ready' | 'failed' | 'applied' | 'discarded'
  created_at: string
  photos: Array<{ n: number; status: 'reading' | 'done' | 'failed'; reason: 'unreadable' | 'unavailable' | null; dishes: number; width: number; height: number }>
  items: FakeImportItem[]
  result: { created: number; repriced: number } | null
}

export const menuPicture = (n: number): string => join(__dirname, 'pictures', `menu-${n}.jpg`)

type VariantRow = [string | null, string, number | null, string | null, number[]]

const dish = (key: string, [x, y, w, h]: number[], name: string, heading: string, category: number, variants: VariantRow[]): FakeImportItem => ({
  key,
  photo: Number(key.split('-')[0]),
  box: { x, y, w, h },
  name,
  heading,
  category_id: category,
  variants: variants.map(([portion, unit, price, reason, options]) => ({ name: portion, unit: unit as 'piece' | 'kg', price, reason: reason as FakeImportVariant['reason'], options })),
  existing: null,
})

// What is on the two pictures: 21 dishes, three prices of which have to be said
const DISHES = [
  dish('1-1', [0.127, 0.216, 0.739, 0.031], 'Mastava', 'BIRINCHI TAOMLAR', 4, [[null, 'piece', null, 'unreadable', []]]),
  dish('1-2', [0.127, 0.259, 0.739, 0.031], "Sho'rva", 'BIRINCHI TAOMLAR', 4, [[null, 'piece', 32000, null, []]]),
  dish('1-3', [0.128, 0.303, 0.739, 0.031], "Moshxo'rda", 'BIRINCHI TAOMLAR', 4, [[null, 'piece', 26000, null, []]]),
  dish('1-4', [0.129, 0.346, 0.739, 0.031], "Lag'mon", 'BIRINCHI TAOMLAR', 4, [[null, 'piece', 35000, null, []]]),
  dish('1-5', [0.13, 0.439, 0.739, 0.031], "To'y oshi", 'IKKINCHI TAOMLAR', 2, [['Yarim', 'piece', 24000, null, []], ["To'liq", 'piece', 38000, null, []]]),
  dish('1-6', [0.131, 0.483, 0.739, 0.031], 'Manti, 5 dona', 'IKKINCHI TAOMLAR', 2, [[null, 'piece', 35000, null, []]]),
  dish('1-7', [0.131, 0.526, 0.739, 0.031], 'Qozon kabob', 'IKKINCHI TAOMLAR', 2, [[null, 'kg', 190000, null, []]]),
  dish('1-8', [0.132, 0.569, 0.739, 0.031], 'Dimlama', 'IKKINCHI TAOMLAR', 2, [[null, 'piece', 40000, null, []]]),
  dish('1-9', [0.133, 0.663, 0.739, 0.031], "Mol go'shti shashlik", 'KABOBLAR, 1 SIX', 5, [['1 six', 'piece', 22000, null, []]]),
  dish('1-10', [0.134, 0.706, 0.739, 0.031], "Qo'y go'shti shashlik", 'KABOBLAR, 1 SIX', 5, [['1 six', 'piece', null, 'corrected', [28000, 25000]]]),
  dish('1-11', [0.136, 0.749, 0.739, 0.031], 'Tovuq shashlik', 'KABOBLAR, 1 SIX', 5, [['1 six', 'piece', 18000, null, []]]),
  dish('1-12', [0.136, 0.793, 0.739, 0.031], 'Jigar shashlik', 'KABOBLAR, 1 SIX', 5, [['1 six', 'piece', 16000, null, []]]),
  dish('2-1', [0.137, 0.188, 0.739, 0.036], 'Achchiq-chuchuk', 'SALATLAR', 6, [[null, 'piece', 15000, null, []]]),
  dish('2-2', [0.136, 0.238, 0.739, 0.036], 'Olivye', 'SALATLAR', 6, [[null, 'piece', 22000, null, []]]),
  dish('2-3', [0.134, 0.288, 0.739, 0.036], 'Bahor salati', 'SALATLAR', 6, [[null, 'piece', 18000, null, []]]),
  dish('2-4', [0.132, 0.403, 0.739, 0.036], "Ko'k choy", 'ICHIMLIKLAR', 3, [[null, 'piece', 5000, null, []]]),
  dish('2-5', [0.131, 0.453, 0.739, 0.036], 'Qora choy', 'ICHIMLIKLAR', 3, [[null, 'piece', null, 'zeros', [5000, 50000]]]),
  dish('2-6', [0.13, 0.503, 0.739, 0.036], 'Limonli choy', 'ICHIMLIKLAR', 3, [[null, 'piece', 12000, null, []]]),
  dish('2-7', [0.129, 0.553, 0.739, 0.036], 'Kompot, 1 litr', 'ICHIMLIKLAR', 3, [[null, 'piece', 15000, null, []]]),
  dish('2-8', [0.129, 0.603, 0.739, 0.036], 'Coca-Cola, 1 litr', 'ICHIMLIKLAR', 3, [[null, 'piece', 14000, null, []]]),
  dish('2-9', [0.127, 0.718, 0.739, 0.036], 'Tandir non', 'NON', 7, [[null, 'piece', 4000, null, []]]),
]

export class FakeMenuPhoto {
  /** `features.menu_photo` of the store: off as in every store until a test switches it on. */
  on = false
  /** What a photo gives once it is read, by its number (a test may put its own dishes here). */
  dishes = new Map<number, FakeImportItem[]>([1, 2].map((n) => [n, structuredClone(DISHES.filter((one) => one.photo === n))]))
  current: FakeImport | null = null
  /** Every import there was, by id. */
  imports = new Map<number, FakeImport>()
  /** The answers of this many requests to add the dishes are lost on the way, though the server did its work. */
  loseAnswers = 0
  /** What a photo shows, by its number, when it is not one of the two pages in turn. */
  pictures = new Map<number, string>()
  /** Looks at a request before the server does: a reply of its own (a broken server, a limit), or null. */
  before: (req: FakeRequest) => Reply | null = () => null
  /** Uploads one person may still send this minute; then 429 without a reason. */
  uploadsLeft = 10
  private counter = 11
  private keys = new Map<string, Reply>()

  constructor(private readonly backend: FakeBackend) {}

  /** An import with `photos` pictures, as if they had just arrived. */
  start(photos = 2): FakeImport {
    if (this.current) this.current.status = 'discarded'
    this.current = {
      id: ++this.counter,
      status: 'reading',
      created_at: new Date().toISOString(),
      photos: Array.from({ length: photos }, (_, index) => ({ n: index + 1, status: 'reading', reason: null, dishes: 0, width: 900, height: 1200 })),
      items: [],
      result: null,
    }
    this.imports.set(this.current.id, this.current)
    return this.current
  }

  /** Photo `n` was read, or could not be. */
  finish(n: number, reason: 'unreadable' | 'unavailable' | null = null): void {
    const photo = this.current!.photos.find((one) => one.n === n)!
    photo.status = reason ? 'failed' : 'done'
    photo.reason = reason
    photo.dishes = reason ? 0 : (this.dishes.get(n) ?? []).length
    this.settle()
  }

  /** Both photos read: the import waits to be checked. */
  ready(): FakeImport {
    const opened = this.start()
    this.finish(1)
    this.finish(2)
    return opened
  }

  private settle(): void {
    const opened = this.current!
    const done = opened.photos.filter((one) => one.status === 'done')
    opened.items = done.flatMap((one) => this.dishes.get(one.n) ?? []).map((item) => ({ ...item, existing: this.existing(item) }))
    opened.status = opened.photos.some((one) => one.status === 'reading') ? 'reading' : done.length > 0 ? 'ready' : 'failed'
  }

  private existing(item: FakeImportItem): FakeImportItem['existing'] {
    const plain = (name: string) => name.toLowerCase().replace(/['’ʻ`]/g, '')
    const product = this.backend.menu.products.find((one) => plain(one.name) === plain(item.name))
    if (!product) return null
    const [own, other] = [item.variants[0]?.name, product.variants[0]?.name].map((name) => (!name || name === 'Standart' ? null : plain(name)))
    // Two sizes with names of their own are two things: "yarim" is no price of "to'liq"; nor of a nameless one far from it
    const near = (one: number | null, two: number) => one !== null && Math.max(one, two) <= 1.3 * Math.min(one, two)
    const variant = product.variants.length === 1 && item.variants.length === 1 && (!own || own === other || (!other && near(item.variants[0].price, Number(product.variants[0].price)))) ? product.variants[0] : undefined
    return { product_id: product.id, variant_id: variant?.id ?? null, price: variant ? Number(variant.price) : null }
  }

  /** Puts the dishes on the menu, as somebody's 'add' does. */
  apply(opened: FakeImport, input: Record<string, unknown>): Reply {
    if (opened.status === 'applied') return ok({ ...opened.result, already: true })
    if (opened.status === 'reading') return fail(409, "Rasmlar hali o'qilmoqda.", undefined, { reason: 'menu_import_reading' })
    if (opened.status !== 'ready') return fail(409, 'Bu rasmlar endi ochiq emas.', undefined, { reason: 'menu_import_closed' })
    const items = (input.items ?? []) as Array<{ key: string; name: string; category_id: number; variants: Array<{ name: string | null; unit: 'piece' | 'kg'; price: number }> }>
    const prices = (input.prices ?? []) as Array<{ variant_id: number; price: number; was: number }>
    const errors: Record<string, string[]> = {}
    items.forEach((item, index) => {
      if (item.name.trim() === '') errors[`items.${index}.name`] = ['Taom nomini kiriting.']
      if (/[<>]/.test(item.name)) errors[`items.${index}.name`] = ["Taom nomida < va > belgilari bo'lmasin."]
      if (!Number.isInteger(item.category_id)) errors[`items.${index}.category_id`] = ['Kategoriyani tanlang.']
      item.variants.forEach((variant, at) => {
        if (!Number.isInteger(variant.price) || variant.price < 1) errors[`items.${index}.variants.${at}.price`] = ['Narxni kiriting.']
      })
    })
    if (Object.keys(errors).length > 0) return fail(422, 'The given data was invalid.', errors)
    const variants = this.backend.menu.products.flatMap((product) => product.variants)
    const changed = prices.flatMap((price) => variants.filter((one) => one.id === price.variant_id && Number(one.price) !== price.was))
    if (changed.length > 0) return fail(409, "Bu orada narx o'zgargan.", undefined, { reason: 'price_changed', prices: changed.map((one) => ({ variant_id: one.id, price: Number(one.price) })) })
    for (const price of prices) variants.find((one) => one.id === price.variant_id)!.price = price.price.toFixed(2)
    for (const item of items) {
      this.backend.menu.addProduct({ name: item.name, categoryId: item.category_id, variants: item.variants.map((variant) => ({ name: variant.name ?? '', unit: variant.unit, price: String(variant.price) })) })
    }
    opened.status = 'applied'
    opened.result = { created: items.length, repriced: prices.length }
    if (this.current === opened) this.current = null
    return ok({ ...opened.result, already: false })
  }

  handle(req: FakeRequest, body: Record<string, unknown> | null): Reply | null {
    const instead = this.before(req)
    if (instead) return instead
    if (req.method === 'GET' && req.path === '/v1/features') return ok({ features: { ...(this.on && { menu_photo: true }), ...(this.backend.stockPhoto.on && { stock_photo: true }) } })
    if (!req.path.startsWith('/v1/owner/menu-imports')) return null
    if (!this.on) return fail(403, 'Rasmdan kiritish yoqilmagan.', undefined, { reason: 'menu_photo_off' })
    const form = req.body instanceof FormData ? req.body : null
    // Looked at before the pictures
    if (req.method === 'POST' && form && this.uploadsLeft-- <= 0) return fail(429, 'Too Many Attempts.')

    if (req.path === '/v1/owner/menu-imports' && req.method === 'POST' && form) {
      const known = req.idempotencyKey ? this.keys.get(req.idempotencyKey) : undefined
      if (known) return known
      const photos = form.getAll('photos[]') as File[]
      const heavy = photos.findIndex((photo) => photo.size > 2 * 1024 * 1024 || photo.type !== 'image/jpeg')
      if (heavy >= 0) return fail(422, 'The given data was invalid.', { [`photos.${heavy}`]: ['Rasm 2 MB dan katta.'] })
      const reply = created(this.start(photos.length))
      if (req.idempotencyKey) this.keys.set(req.idempotencyKey, reply)
      return reply
    }
    // What the menu has is looked up anew with every question
    for (const one of this.imports.values()) if (one.status === 'ready') one.items = one.items.map((item) => ({ ...item, existing: this.existing(item) }))
    if (req.path === '/v1/owner/menu-imports/open') return ok(this.current)

    const [, id, rest = ''] = /^\/v1\/owner\/menu-imports\/(\d+)(\/.*)?$/.exec(req.path) ?? []
    const opened = this.imports.get(Number(id))
    if (!opened) return fail(404, 'Topilmadi')
    if (rest === '' && req.method === 'GET') return ok(opened)
    if (rest === '' && req.method === 'DELETE') {
      if (opened.status === 'applied') return fail(409, "Bu ro'yxat yopilgan.", undefined, { reason: 'menu_import_closed' })
      opened.status = 'discarded'
      if (this.current === opened) this.current = null
      return ok(opened)
    }
    if (rest === '/apply' && req.method === 'POST') {
      const nothing = [body?.items, body?.prices].every((list) => Array.isArray(list) && list.length === 0)
      const reply = nothing && opened.status === 'ready' ? fail(422, 'The given data was invalid.', { items: ["Qo'shiladigan taom yo'q."] }) : this.apply(opened, body ?? {})
      if (this.loseAnswers === 0) return reply
      this.loseAnswers--
      return fail(502, 'Bad gateway')
    }
    const n = Number(/^\/photos\/(\d+)$/.exec(rest)?.[1])
    const photo = opened.photos.find((one) => one.n === n)
    if (!photo) return fail(404, 'Topilmadi')
    if (req.method === 'GET') return { status: 200, body: null, headers: { 'Content-Type': 'image/jpeg', 'Cache-Control': 'private, no-cache' }, raw: readFileSync(this.pictures.get(n) ?? menuPicture(((n - 1) % 2) + 1)) }
    if (opened.status === 'applied' || opened.status === 'discarded') return fail(409, 'Bu rasmlar endi ochiq emas.', undefined, { reason: 'menu_import_closed' })
    if (req.method === 'POST' && form) {
      Object.assign(photo, { status: 'reading', reason: null, dishes: 0 })
      this.settle()
      return ok(opened)
    }
    if (req.method === 'DELETE' && opened.photos.length > 1) {
      opened.photos = opened.photos.filter((one) => one !== photo)
      this.settle()
      return ok(opened)
    }
    return fail(409, 'Bu oxirgi rasm.', undefined, { reason: 'menu_import_last_photo' })
  }
}
