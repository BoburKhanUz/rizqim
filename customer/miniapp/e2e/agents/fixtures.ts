// RIZQIM Agents in a browser: launched as from Telegram, the whole API answered inside the page out of the server's own
// answers (packages/api-spec/fixtures/agents), with a small memory of the places behind them.
import { readdirSync, readFileSync } from 'node:fs'
import { expect, test as base, type Page, type Route } from '@playwright/test'

const DIR = new URL('../../../../packages/api-spec/fixtures/agents/', import.meta.url)

interface Fixture { name: string; status: number; response: { success: boolean; message: string; data: Record<string, unknown> } }
const FIXTURES = new Map(readdirSync(DIR).filter((file) => file.endsWith('.json')).map((file) => {
  const fixture = JSON.parse(readFileSync(new URL(file, DIR), 'utf8')) as Fixture
  return [fixture.name, fixture]
}))

export function fixture(name: string): Fixture {
  const found = FIXTURES.get(name)
  if (!found) throw new Error(`No fixture ${name}`)
  return structuredClone(found)
}
const dataOf = (name: string) => fixture(name).response.data

// eslint-disable-next-line @typescript-eslint/no-explicit-any
type Json = any

export const uuidOf = (place: number) => `0198c0de-0000-4000-8000-00000000000${place}`
/** What the owner reads out to the agent. */
export const CODE = '481516'
/** Where the phone is. */
export const HERE = { latitude: 41.2761, longitude: 69.2041 }

/** A picture of one colour, as the phone's camera gives one. */
export const PHOTO = { name: 'photo.png', mimeType: 'image/png', buffer: Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==', 'base64') }

export class AgentsApi {
  places = new Map<string, Json>()
  session: Fixture = fixture('agents.session')
  me: Json = dataOf('agents.me')
  today: Json = dataOf('agents.today')
  similar: Json = dataOf('agents.similar')
  /** This month's pay, and the one before it. */
  pay: Json = dataOf('agents.pay')
  paidMonth: Json = dataOf('agents.pay.past')
  /** Answers given once in place of the usual one: "PUT /places" -> a fixture's name. */
  next = new Map<string, string>()
  /** The paths of a PUT the server finds wrong ("menu.1.price"): it takes nothing of it then. */
  wrong: (body: Json) => string[] = () => []
  /** false: nothing gets through. */
  online = true
  requests: { method: string; path: string; body: Json; key: string | null }[] = []
  unhandled: string[] = []

  constructor() {
    for (const [name, one] of FIXTURES) if (/^agents\.place\.\w+$/.test(name)) this.places.set(one.response.data.uuid as string, structuredClone(one.response.data))
  }

  sent = (method: string, path: RegExp) => this.requests.filter((request) => request.method === method && path.test(request.path))

  private missing(place: Json): Json[] {
    const labels: Record<string, string> = Object.fromEntries((dataOf('agents.place.draft').missing as Json[]).map(({ key, label }) => [key, label]))
    const without: Record<string, boolean> = {
      point: place.lat === null, address: !place.address, district: !place.district, photo: !place.photo_at, consent: !place.consent.given_at,
      dishes: place.menu.length < (this.me.texts.min_dishes ?? 1), hours: !place.work?.open, way: !place.work?.delivery && !place.work?.pickup, staff: !place.work?.staff,
    }
    return Object.keys(without).filter((key) => without[key]).map((key) => ({ key, label: labels[key] ?? key }))
  }

  private step(place: Json, step: string, label: string): Json {
    Object.assign(place, { step, step_label: label, editable: ['draft', 'lead', 'agreed', 'returned'].includes(step) })
    return place
  }

  /** [status, body] of one request. */
  answer(method: string, path: string, query: URLSearchParams, body: Json): [number, Json] {
    const of = (name: string): [number, Json] => [fixture(name).status, fixture(name).response]
    const ok = (data: unknown): [number, Json] => [200, { success: true, message: '', data }]
    const once = [...this.next.keys()].find((key) => key === `${method} ${path}` || key === `${method} ${path.replace(/[0-9a-f-]{36}/, ':uuid')}`)
    if (once) {
      const name = this.next.get(once)!
      this.next.delete(once)
      return of(name)
    }
    if (path === '/session') return [this.session.status, this.session.response]
    if (path === '/me') return ok(this.me)
    if (path === '/today') return ok(this.today)
    if (path === '/similar') return ok(this.similar)
    if (path === '/pay') return ok(query.get('month') === this.paidMonth.month ? this.paidMonth : this.pay)
    if (path === '/pay/disputes') {
      const same = this.pay.disputes.find(({ uuid }: Json) => uuid === body.uuid)
      const place = this.pay.places.find(({ uuid }: Json) => uuid === body.place_uuid)
      const labels: Record<string, string> = { orders: 'Buyurtma kam yozilgan', opening: 'Ochilgan joy haqi yozilmagan', other: 'Boshqa' }
      const sent = same ?? { ...dataOf('agents.pay_dispute'), uuid: body.uuid, kind: body.kind, kind_label: labels[body.kind], month: body.month, text: body.text, place: place ? { uuid: place.uuid, name: place.name } : null }
      if (!same) this.pay.disputes.unshift(sent)
      return [201, { success: true, message: '', data: sent }]
    }
    if (path === '/geocode/reverse') return ok({ address: "Navoiy ko'chasi, 24", lat: Number(query.get('lat')), lng: Number(query.get('lng')), district: 'Chilonzor tumani', region: null })
    if (path === '/places') {
      const q = (query.get('q') ?? '').toLowerCase()
      const all = [...this.places.values()]
      const counts = Object.fromEntries(['draft', 'lead', 'agreed', 'in_review', 'returned', 'approved', 'open', 'released'].map((step) => [step, all.filter((place) => place.step === step).length]))
      const places = all.filter((place) => (!query.get('step') || place.step === query.get('step')) && place.name.toLowerCase().includes(q))
      return ok({ places, counts, total: places.length, page: 1, has_more: false })
    }
    const [, uuid, act = ''] = /^\/places\/([0-9a-f-]{36})\/?(.*)$/.exec(path) ?? []
    const place = this.places.get(uuid)
    if (method === 'PUT' && uuid) {
      if (place && body.version == null) return of('agents.update.409.place_exists')
      if (place && body.version !== place.version) return [409, { ...fixture('agents.update.409.version_changed').response, data: { reason: 'version_changed', place } }]
      if (!place && !(body.name && body.kind)) return [422, { success: false, message: 'Nomi kerak.', data: { reason: 'validation', errors: { name: ['Nomi kerak.'] } } }]
      const wrong = this.wrong(body)
      if (wrong.length > 0) return [422, { success: false, message: `${wrong[0]} noto'g'ri.`, data: { reason: 'validation', errors: Object.fromEntries(wrong.map((path) => [path, [`${path} noto'g'ri.`]])) } }]
      const now = place ?? { ...dataOf('agents.place.draft'), uuid, version: 0, events: [{ kind: 'created', label: "Joy qo'shildi", at: '2027-02-03T07:00:00+00:00' }] }
      for (const name of ['name', 'kind', 'address', 'owner_name', 'owner_phone', 'tin', 'menu', 'work']) if (name in body) now[name] = body[name]
      if ('point' in body) Object.assign(now, { lat: body.point?.lat ?? null, lng: body.point?.lng ?? null })
      if ('district_id' in body) now.district = this.me.districts.find(({ id }: Json) => id === body.district_id) ?? null
      now.version += 1
      now.missing = this.missing(now)
      this.places.set(uuid, now)
      return ok(now)
    }
    if (!place) return of('agents.404.not_found')
    if (method === 'GET' && act === '') return ok(place)
    if (act === 'photo') {
      const kind = body === 'stand' ? 'stand' : 'outside'
      place[kind === 'stand' ? 'stand_photo_at' : 'photo_at'] = '2027-02-03T09:25:00+00:00'
      if (kind === 'stand') place.checks.stand = { done: true, at: '2027-02-03T09:25:00+00:00' }
      return ok(place)
    }
    if (act === 'consent/send') return of('agents.consent_send')
    if (act === 'consent') {
      if (body.code !== CODE) return of('agents.consent.422.code_invalid')
      place.consent = { asked_at: '2027-02-03T09:10:00+00:00', given_at: '2027-02-03T09:12:00+00:00' }
      return ok(this.step(place, 'agreed', 'Rozilik olingan'))
    }
    if (act === 'submit') {
      const missing = this.missing(place)
      if (missing.length > 0) return [422, { ...fixture('agents.submit.422.incomplete').response, data: { reason: 'incomplete', missing } }]
      return ok(this.step(place, 'in_review', 'Tekshirilmoqda'))
    }
    if (act === 'checks') {
      place.checks.staff_trained = { done: body.staff_trained, at: '2027-02-03T09:20:00+00:00' }
      return ok(place.checks)
    }
    if (act === 'test-order') {
      place.checks.test_order = { state: 'waiting', expires_at: new Date(Date.now() + 300_000).toISOString(), passed_at: null }
      return ok(place.checks.test_order)
    }
    if (act === 'open') {
      place.events.push({ kind: 'opened', label: 'Joy ochildi', at: '2027-02-03T09:45:00+00:00' })
      return ok(this.step(place, 'open', 'Ishlayapti'))
    }
    if (act === 'contacted') return ok(Object.assign(place, { contacted: true }))
    if (act === 'pos-wanted') return ok(Object.assign(place, { pos_wanted: true }))
    if (act === 'give-up') return ok(this.step(place, 'released', "Bo'shatildi"))
    this.unhandled.push(`${method} ${path}`)
    return [404, { success: false, message: '', data: { reason: 'not_found' } }]
  }

  /** The restaurant pressed "Qabul qilish" on the test order. */
  acceptTest(uuid: string): void {
    const { checks } = this.places.get(uuid)
    Object.assign(checks, { alarm: { done: true, staff_name: 'Dilnoza' }, test_order: { state: 'passed', expires_at: null, passed_at: '2027-02-03T09:40:00+00:00' }, can_open: checks.staff_trained.done && checks.stand.done })
  }

  async handle(route: Route): Promise<void> {
    if (!this.online) return route.abort('internetdisconnected')
    const request = route.request()
    const url = new URL(request.url())
    const path = url.pathname.replace('/api/v1/agents', '')
    const form = request.headers()['content-type']?.startsWith('multipart/')
    const body: Json = form ? /name="kind"\r\n\r\n(\w+)/.exec(request.postDataBuffer()?.toString('latin1') ?? '')?.[1] : request.postData() ? request.postDataJSON() : null
    this.requests.push({ method: request.method(), path, body, key: request.headers()['idempotency-key'] ?? null })
    if (request.method() === 'GET' && /\/photo\/\w+$/.test(path)) return route.fulfill({ contentType: 'image/png', body: PHOTO.buffer })
    const [status, json] = this.answer(request.method(), path, url.searchParams, body)
    await route.fulfill({ status, json })
  }
}

// One tile for the whole map: streets, near enough
const TILE = `<svg xmlns="http://www.w3.org/2000/svg" width="256" height="256"><rect width="256" height="256" fill="#eef1e6"/><path d="M0 70h256M0 190h256M60 0v256M200 0v256" stroke="#fff" stroke-width="14"/><path d="M0 130h256M130 0v256" stroke="#fff" stroke-width="6"/></svg>`

async function launch(page: Page): Promise<void> {
  await page.addInitScript(() => {
    const key = '__telegram__initParams'
    if (sessionStorage.getItem(key) === null) {
      // Before 8.0 Telegram has no position of its own to ask, and nobody would answer here: the browser's is used
      const user = encodeURIComponent(JSON.stringify({ id: 1, first_name: 'Sardor' }))
      sessionStorage.setItem(key, JSON.stringify({ tgWebAppData: `user=${user}&auth_date=1&hash=e2e`, tgWebAppVersion: '7.10', tgWebAppPlatform: 'web' }))
    }
  })
}

export const test = base.extend<{ api: AgentsApi }>({
  api: [async ({ page, context }, use) => {
    const api = new AgentsApi()
    const errors: string[] = []
    page.on('pageerror', (error) => errors.push(String(error)))
    await context.grantPermissions(['geolocation'])
    await context.setGeolocation(HERE)
    await launch(page)
    await page.route('**/*', (route) => (route.request().url().startsWith('http://127.0.0.1') ? route.fallback() : route.abort()))
    await page.route('https://tile.openstreetmap.org/**', (route) => route.fulfill({ contentType: 'image/svg+xml', body: TILE }))
    await page.route('**/api/v1/agents/**', (route) => api.handle(route))
    await use(api)
    expect(api.unhandled, 'API calls the fake does not know').toEqual([])
    expect(errors, 'uncaught errors in the page').toEqual([])
  }, { auto: true }],
})

export { expect }

/** The internet goes, and comes back: the phone says so, and nothing gets through. */
export async function internet(page: Page, api: AgentsApi, on: boolean): Promise<void> {
  api.online = on
  await page.context().setOffline(!on)
}

export const button = (page: Page, name: string | RegExp) => page.getByRole('button', { name })

/** The main button, as a person presses it: one just come up under the finger is not taken (src/hooks/pressGuard.ts). */
export async function press(page: Page, name: string | RegExp): Promise<void> {
  const main = page.getByTestId('bottom-dock').getByRole('button', { name })
  await expect(main).toBeVisible()
  await page.waitForTimeout(750)
  await main.click()
}

/** The fourth step: the restaurant delivers itself, its owner takes the orders. */
export async function work(page: Page, fee = '12000'): Promise<void> {
  await button(page, "O'zi yetkazadi").click()
  await button(page, /^Yetkazish narxi/).click()
  await page.getByLabel("So'mda, bepul bo'lsa 0").fill(fee)
  await page.waitForTimeout(750) // as press()
  await button(page, 'Tayyor').click()
  await button(page, /Buyurtma kimga keladi/).click()
  await button(page, "Restoran egasining o'zi").click()
  await page.waitForTimeout(750)
  await button(page, 'Tayyor').click()
}

/** From "Yangi joy" to the first step of a new place. */
export async function begin(page: Page, name = 'Choyxona Namuna'): Promise<string> {
  await page.goto('/agents/yangi')
  await page.getByLabel('Joyning nomi').fill(name)
  await button(page, /davom etish/i).click()
  await expect(page.getByRole('heading', { name: 'Joy haqida' })).toBeVisible()
  return /joylar\/([^/]+)\//.exec(page.url())![1]
}

export async function addDish(page: Page, name: string, price: string, category = 'Issiq taomlar'): Promise<void> {
  const sheet = page.getByRole('dialog')
  await sheet.getByLabel('Nomi').fill(name)
  await sheet.getByLabel("Narxi, so'm").fill(price)
  await sheet.getByRole('button', { name: category }).click()
  await page.waitForTimeout(750) // as press()
  await sheet.getByRole('button', { name: 'Saqlash va yana' }).click()
  await expect(sheet.getByLabel('Nomi')).toHaveValue('')
}
