// The catalogue screens in both builds (C1-W4): e2e/catalog.spec.ts runs these in the Telegram build,
// e2e/app/catalog.spec.ts in the installed app's. The bigger shop is made here, by standing in front of FakeApi.handle.
import { readFileSync } from 'node:fs'
import { createRequire } from 'node:module'
import { deflateSync } from 'node:zlib'
import { expect, type Locator, type Page } from '@playwright/test'
import type { FakeApi } from './fakeApi'
import { listManyStores, scrollDownTo } from './scrollRestoreFlow'

/** Where the pictures of the shop are: the API's own origin in the app (its Content-Security-Policy lets them in). */
export const PICTURES = 'http://api.app.test/pictures'

function png(width: number, height: number, rgb: [number, number, number]): Buffer {
  const table = Array.from({ length: 256 }, (_, n) => { let c = n; for (let k = 0; k < 8; k++) c = c & 1 ? 0xedb88320 ^ (c >>> 1) : c >>> 1; return c >>> 0 })
  const crc = (data: Buffer) => { let c = 0xffffffff; for (const byte of data) c = table[(c ^ byte) & 255] ^ (c >>> 8); return (c ^ 0xffffffff) >>> 0 }
  const chunk = (type: string, data: Buffer) => {
    const body = Buffer.concat([Buffer.from(type), data])
    const out = Buffer.alloc(body.length + 8)
    out.writeUInt32BE(data.length, 0)
    body.copy(out, 4)
    out.writeUInt32BE(crc(body), body.length + 4)
    return out
  }
  const header = Buffer.alloc(13)
  header.writeUInt32BE(width, 0)
  header.writeUInt32BE(height, 4)
  header.set([8, 2, 0, 0, 0], 8)
  const row = Buffer.concat([Buffer.from([0]), Buffer.alloc(width * 3, Buffer.from(rgb))])
  return Buffer.concat([Buffer.from('89504e470d0a1a0a', 'hex'), chunk('IHDR', header), chunk('IDAT', deflateSync(Buffer.concat(Array(height).fill(row)))), chunk('IEND', Buffer.alloc(0))])
}

const COLORS: Array<[number, number, number]> = [[214, 120, 60], [120, 160, 80], [190, 60, 60], [230, 180, 80]]
const thumbs = (name: string) => ({ sm: `${PICTURES}/thumbs/${name}-sm.png`, md: `${PICTURES}/thumbs/${name}-md.png` })

export interface PictureServer {
  /** The names asked for, oldest first. */
  asked: string[]
}

/** Answers the pictures after `delay` ms; one whose name has "broken" in it does not exist. */
export async function servePictures(page: Page, delay = 0): Promise<PictureServer> {
  const asked: string[] = []
  await page.route(`${PICTURES}/**`, async (route) => {
    const name = new URL(route.request().url()).pathname.replace('/pictures/', '')
    asked.push(name)
    if (delay) await new Promise((resolve) => setTimeout(resolve, delay))
    if (name.includes('broken')) return route.fulfill({ status: 404, body: '' })
    const color = COLORS[[...name].reduce((sum, char) => sum + char.charCodeAt(0), 0) % COLORS.length]
    // Not the shape of any box it is shown in: a box that took the picture's shape would move the page
    await route.fulfill({ status: 200, contentType: 'image/png', body: png(name.includes('-sm') ? 160 : 480, name.includes('-sm') ? 220 : 660, color) })
  })
  return { asked }
}

/** A shop with pictures, descriptions of any length, banners, sub-categories and 45 stores. */
export function makeBigShop(api: FakeApi): void {
  const plain = api.products[1]
  api.products[0].description = "Mol go'shti, pomidor, bodring, chips va maxsus sous, yangi yopilgan yupqa nonda"
  for (let i = 0; i < 40; i++) {
    const id = 500 + i
    api.products.push({
      ...plain,
      id,
      uuid: `a000${id}0-0000-4000-8000-000000000000`,
      name: i % 3 === 0 ? `Taom ${i} uzun nomli maxsus taom ikki qatorda` : `Taom ${i}`,
      description: i % 2 === 0 ? "Pishloq, qo'ziqorin va ko'katlar bilan, uy usulida, issiq holda beriladi" : null,
      category_id: i % 2 === 0 ? 2 : 3,
      variants: plain.variants.map((variant) => ({ ...variant, id, uuid: `b000${id}0-0000-4000-8000-000000000000`, product_id: id })),
    })
  }
  for (const product of api.products) {
    product.image_url = `${PICTURES}/dish${product.id}.png`
    product.image_thumb_urls = product.id % 2 === 0 ? thumbs(`dish${product.id}`) : null
  }
  api.store.logo_url = `${PICTURES}/logo.png`
  api.store.banner_url = `${PICTURES}/cover.png`
  api.store.description = 'Milliy va fast food taomlari, 2012-yildan beri'
  api.store.min_order = 30000
  listManyStores(api)

  const handle = api.handle.bind(api)
  api.handle = (...args) => {
    const answer = handle(...args)
    const [method, path, query] = args
    if (method !== 'GET' || path !== '/catalog') return answer
    const body = structuredClone(answer.body) as { data: { categories: Array<Record<string, unknown>>; products: Array<Record<string, unknown>>; promos?: unknown[] } }
    const [main] = body.data.categories
    const names = ['Lavashlar', 'Burgerlar va sendvichlar', 'Ichimliklar', 'Shirinliklar', 'Salatlar']
    body.data.categories = [
      { ...main, image_url: `${PICTURES}/category.png`, image_thumb_urls: thumbs('category') },
      ...names.map((name, i) => ({ ...main, id: i + 2, uuid: `c000000${i}-0000-4000-8000-000000000009`, name, parent_id: 1 })),
      { ...main, id: 20, uuid: 'c0000020-0000-4000-8000-000000000009', name: 'Milliy taomlar', image_url: `${PICTURES}/broken.png` },
    ]
    if (!query.store_id) {
      const known = new Map(api.products.map((product) => [product.id, product]))
      for (const card of body.data.products) card.image_thumb_urls = known.get(card.id as number)?.image_thumb_urls ?? null
      body.data.promos = [1, 2].map((id) => ({ id, title: `${id * 10}% chegirma`, image_url: `${PICTURES}/promo${id}.png`, store_uuid: api.store.uuid, product_id: null }))
    }
    return { ...answer, body }
  }
}

/** Every answer of the API takes this long. Registered last, so it is asked first. */
export async function slowApi(page: Page, delay: number): Promise<void> {
  await page.route('**/api/v1/**', async (route) => {
    if (route.request().method() === 'GET') await new Promise((resolve) => setTimeout(resolve, delay))
    await route.fallback()
  })
}

// --- Nothing jumps ----------------------------------------------------------------------------------------------------

type Shift = { value: number; moved: string[] }

/** Notes every layout shift the customer did not cause by a tap. Call it before the page is opened. */
export async function watchShifts(page: Page): Promise<void> {
  await page.addInitScript(() => {
    const shifts: Array<{ value: number; moved: string[] }> = []
    ;(window as unknown as { __shifts: typeof shifts }).__shifts = shifts
    new PerformanceObserver((list) => {
      for (const entry of list.getEntries() as Array<PerformanceEntry & { value: number; hadRecentInput: boolean; sources: Array<{ node: Node | null; previousRect: DOMRect; currentRect: DOMRect }> }>) {
        if (entry.hadRecentInput) continue
        shifts.push({
          value: entry.value,
          moved: entry.sources.map(({ node, previousRect: a, currentRect: b }) => `${node instanceof HTMLElement ? `${node.tagName}.${node.className}`.slice(0, 80) : node?.nodeName} ${Math.round(a.x)},${Math.round(a.y)} ${Math.round(a.width)}x${Math.round(a.height)} -> ${Math.round(b.x)},${Math.round(b.y)} ${Math.round(b.width)}x${Math.round(b.height)}`),
        })
      }
    }).observe({ type: 'layout-shift', buffered: true })
  })
}

export const shiftsOf = (page: Page): Promise<Shift[]> => page.evaluate(() => (window as unknown as { __shifts: Shift[] }).__shifts)

/** Every picture on the screen has come (or failed). */
export async function picturesDone(page: Page): Promise<void> {
  await expect
    .poll(() => page.evaluate(() => [...document.images].filter((image) => { const box = image.getBoundingClientRect(); return box.bottom > 0 && box.top < innerHeight && box.right > 0 && box.left < innerWidth && !image.complete }).length), { timeout: 15_000 })
    .toBe(0)
  await page.waitForTimeout(150)
}

/** The list comes exactly where its skeleton stood, under a search field that did not move. Call it while the page loads. */
export async function listComesInItsPlace(page: Page): Promise<void> {
  const places = () => page.evaluate(() => {
    const top = (element: Element | null | undefined) => (element ? Math.round(element.getBoundingClientRect().top) : null)
    const loading = document.querySelector('[aria-busy="true"]')
    return { loading: loading !== null, field: top(document.querySelector('input')), first: top(loading ? loading.firstElementChild : document.querySelector('article')) }
  })
  await expect(page.locator('[aria-busy="true"]')).toBeVisible()
  const before = await places()
  expect(before.loading).toBe(true)
  await expect(page.getByRole('article').first()).toBeVisible()
  expect(await places()).toEqual({ ...before, loading: false })
}

/** The page is there with its pictures, is scrolled through, and nothing on it ever moved by itself. */
export async function nothingJumped(page: Page, scrollTo = 1500): Promise<void> {
  await picturesDone(page)
  expect(await shiftsOf(page)).toEqual([])
  if (scrollTo > 0) await scrollDownTo(page, scrollTo)
  await picturesDone(page)
  expect(await shiftsOf(page)).toEqual([])
}

// --- The dish sheet ---------------------------------------------------------------------------------------------------

export async function openDishSheet(page: Page, api: FakeApi, dish = 'Burger'): Promise<Locator> {
  await page.goto(`/store/${api.store.uuid}`)
  await page.getByRole('button', { name: `Qo'shish: ${dish}` }).click()
  const sheet = page.getByRole('dialog', { name: dish })
  await expect(sheet).toBeVisible()
  await sheet.evaluate((panel) => Promise.all(panel.getAnimations().map((animation) => animation.finished)))
  return sheet
}

/** Nothing of the sheet shows under its pinned button, wherever the sheet is scrolled to. */
export async function buttonCoversTheBottom(page: Page, sheet: Locator, inset: number): Promise<void> {
  // The phone's gesture bar
  await page.evaluate((px) => document.documentElement.style.setProperty('--rz-tg-safe-bottom', `${px}px`), inset)
  const places = await sheet.evaluate((panel) => {
    const max = panel.scrollHeight - panel.clientHeight
    return [0, 0.25, 0.5, 0.75, 1].map((part) => {
      panel.scrollTop = Math.round(max * part)
      const box = panel.getBoundingClientRect()
      const button = [...panel.querySelectorAll('button')].at(-1)!
      const pinned = button.parentElement!
      const under = new Set<string>()
      for (let y = Math.ceil(button.getBoundingClientRect().bottom) + 1; y < box.bottom - 0.5; y += 2) {
        for (let x = box.left + 6; x < box.right; x += 24) {
          const top = document.elementFromPoint(x, y)
          if (top && !pinned.contains(top)) under.add(`${top.tagName} "${(top.textContent ?? '').slice(0, 30)}" at ${Math.round(x)},${Math.round(y)}`)
        }
      }
      return { max, under: [...under], gap: Math.round(box.bottom - pinned.getBoundingClientRect().bottom), room: Math.round(box.bottom - button.getBoundingClientRect().bottom) }
    })
  })
  expect(places[0].max, 'the sheet is longer than the screen').toBeGreaterThan(100)
  for (const place of places) {
    expect(place.under).toEqual([])
    expect(place.gap).toBe(0)
    // The button itself stays above the gesture bar
    expect(place.room).toBeGreaterThanOrEqual(inset + 12)
  }
}

// --- Chips ------------------------------------------------------------------------------------------------------------

/** The rows of filter chips scroll, and neither starts nor is drawn within 16px of the screen's edges. */
export async function chipsKeepOffTheEdges(page: Page, chip: string): Promise<void> {
  const row = page.getByRole('button', { name: chip, exact: true }).locator('xpath=..')
  await expect(row).toBeVisible()
  const width = page.viewportSize()!.width
  for (const toEnd of [false, true]) {
    const { box, scrolls } = await row.evaluate((element, end) => {
      element.scrollLeft = end ? element.scrollWidth : 0
      const { left, right } = element.getBoundingClientRect()
      return { box: { left, right }, scrolls: element.scrollWidth > element.clientWidth }
    }, toEnd)
    expect(scrolls, 'the row is longer than the screen').toBe(true)
    expect(box.left).toBeGreaterThanOrEqual(16)
    expect(box.right).toBeLessThanOrEqual(width - 16)
  }
}

// --- Long lists -------------------------------------------------------------------------------------------------------

/** Of a long list only what is near the screen is laid out; the rest comes when it is scrolled to. */
export async function farRowsAreNotDrawn(rows: Locator): Promise<void> {
  await expect(rows.first()).toBeVisible()
  const drawn = () => rows.evaluateAll((items) => items.map((item) => item.firstElementChild!.checkVisibility({ contentVisibilityAuto: true } as CheckVisibilityOptions)))
  await expect.poll(async () => (await drawn()).at(-1)).toBe(false)
  expect((await drawn())[0]).toBe(true)
  expect((await drawn()).filter(Boolean).length).toBeLessThan((await rows.count()) - 5)
  await rows.last().scrollIntoViewIfNeeded()
  await expect.poll(async () => (await drawn()).at(-1)).toBe(true)
}

// --- Reading the screen aloud -----------------------------------------------------------------------------------------

let axeSource: string | undefined

/**
 * What a screen reader could not use, checked in the page itself: a control without a name, a picture without `alt`, an
 * id used twice, a control inside another one, a hidden control the focus still reaches, a page without its h1. And
 * axe-core's serious and critical findings.
 */
export async function unreadable(page: Page): Promise<string[]> {
  // Every state is judged in its own colours, never on the way from one to the next: an answer of the server that comes in
  // the middle of this turns a button from off to on, and its half-way colour is nobody's
  const still = await page.addStyleTag({ content: '*, ::before, ::after { transition: none !important }' })
  // Half-faded words have no colours to judge
  await page.evaluate(() => Promise.all(document.getAnimations().filter((animation) => animation.effect?.getTiming().iterations !== Infinity).map((animation) => animation.finished.catch(() => null))))
  const found = await page.evaluate(() => {
    const problems: string[] = []
    const say = (what: string, element: Element) => problems.push(`${what}: ${element.outerHTML.slice(0, 140)}`)
    const nameOf = (element: Element): string => {
      const by = element.getAttribute('aria-labelledby')
      if (by) return by.split(/\s+/).map((id) => document.getElementById(id)?.textContent ?? '').join(' ').trim()
      const labels = [...((element as HTMLInputElement).labels ?? [])].map((label) => label.textContent ?? '').join(' ')
      return (element.getAttribute('aria-label') ?? (labels.trim() || element.textContent) ?? '').trim()
    }
    const CONTROL = 'a[href], button, input, select, textarea, [role="tab"], [role="radio"], [role="checkbox"]'
    for (const element of document.querySelectorAll(CONTROL)) {
      const hidden = element.closest('[aria-hidden="true"]')
      if (hidden && (element as HTMLElement).tabIndex >= 0) say('hidden but reached by the focus', element)
      if (!hidden && !nameOf(element)) say('no name', element)
      if (element.parentElement?.closest('a[href], button')) say('a control inside a control', element)
    }
    for (const element of document.querySelectorAll('[role="dialog"], [role="radiogroup"], [role="tablist"], section[aria-label], nav')) if (!nameOf(element)) say('no name', element)
    for (const image of document.querySelectorAll('img:not([alt])')) say('no alt', image)
    const ids = [...document.querySelectorAll('[id]')].map((element) => element.id)
    for (const id of new Set(ids.filter((id, i) => ids.indexOf(id) !== i))) problems.push(`the id ${id} is used twice`)
    if (document.querySelectorAll('h1').length !== 1) problems.push(`${document.querySelectorAll('h1').length} h1 on the page`)
    return problems
  })
  if (!(await page.evaluate(() => 'axe' in window))) await page.evaluate((axeSource ??= readFileSync(createRequire(import.meta.url).resolve('axe-core/axe.min.js'), 'utf8')))
  const violations = await page.evaluate(async () => {
    type Axe = { run(context: Document, options: object): Promise<{ violations: Array<{ id: string; impact: string; nodes: Array<{ html: string; failureSummary: string }> }> }> }
    const { violations } = await (window as unknown as { axe: Axe }).axe.run(document, { resultTypes: ['violations'] })
    return violations.filter(({ impact }) => impact === 'serious' || impact === 'critical').flatMap(({ id, impact, nodes }) => nodes.map(({ html, failureSummary }) => `axe ${impact} ${id}: ${html.slice(0, 160)} ${failureSummary.replace(/\s+/g, ' ').slice(0, 200)}`))
  })
  // The one label under 4.5:1, by the owner's decision of 31.12.2026 (docs/DESIGN.md): the open tab, in the action's orange on
  // white. Any other colours of it, and any other words, are still a finding
  const allowed = (finding: string) => finding.startsWith('axe serious color-contrast: <span data-tab-label') && /foreground color: #f4590b, background color: #ffffff/.test(finding)
  await still.evaluate((style) => style.parentNode?.removeChild(style))
  return [...found, ...violations.filter((finding) => !allowed(finding))]
}
