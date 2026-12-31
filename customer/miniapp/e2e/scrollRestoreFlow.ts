// The place in a list is kept, in both builds (C1-W3): e2e/scroll-restore.spec.ts runs it in the Telegram build,
// e2e/app/shell.spec.ts in the installed app's. Long lists are made here, by standing in front of FakeApi.handle.
import { expect, type Page } from '@playwright/test'
import { pause } from './cartFlow'
import type { FakeApi } from './fakeApi'

/** GET /stores (paged) lists `count` stores: the fake's own one first, then its copies under other names. */
export function listManyStores(api: FakeApi, count = 45): void {
  const handle = api.handle.bind(api)
  api.handle = (...args) => {
    const answer = handle(...args)
    const [method, path, query] = args
    const body = answer.body as { data?: unknown; meta?: Record<string, unknown> }
    if (method !== 'GET' || path !== '/stores' || query.page === undefined || !Array.isArray(body.data)) return answer
    const first = { ...api.store, accepting_orders: true }
    const all = Array.from({ length: count }, (_, i) => (i === 0 ? first : { ...first, id: 1000 + i, uuid: `5${String(i).padStart(7, '0')}-0000-4000-8000-000000000000`, name: `Oshxona ${i}` }))
    const page = Number(query.page)
    const perPage = Number(query.per_page) || 20
    return {
      ...answer,
      body: { ...body, data: all.slice((page - 1) * perPage, page * perPage), meta: { page, per_page: perPage, total: count, last_page: Math.ceil(count / perPage) } },
    }
  }
  // Every one of them opens the menu of the fake's store
  const withMenus = api.handle
  api.handle = (method, path, query, ...rest) =>
    withMenus(method, path, path === '/catalog' && query.store_id?.startsWith('5') ? { ...query, store_id: api.store.uuid } : query, ...rest)
}

export const scrollY = (page: Page): Promise<number> => page.evaluate(() => Math.round(window.scrollY))

/** Scrolls as a finger does: in steps, so that a paged list loads its next pages. */
export async function scrollDownTo(page: Page, y: number): Promise<number> {
  await expect
    .poll(async () => {
      await page.mouse.wheel(0, 500)
      return scrollY(page)
    }, { intervals: [60], timeout: 20_000 })
    .toBeGreaterThan(y)
  // Settled: no wheel step still on its way
  let last = -1
  await expect.poll(async () => { const now = await scrollY(page); const still = now === last; last = now; return still }, { intervals: [120] }).toBe(true)
  return scrollY(page)
}

/** Stores list, scrolled down -> a store -> back (as `goBack` does it): the same place, the same card under the finger. */
export async function storesListKeepsItsPlace(page: Page, goBack: () => Promise<unknown>): Promise<void> {
  const left = await scrollDownTo(page, 2600)
  // The card in the middle of the screen, and where it is
  const card = await page.evaluate(() => {
    const link = document.elementsFromPoint(window.innerWidth / 2, window.innerHeight / 2).map((el) => el.closest('article, li, a')).find(Boolean)
    const box = (link as HTMLElement).getBoundingClientRect()
    return { text: (link as HTMLElement).innerText.split('\n').find((line) => line.startsWith('Oshxona')) ?? '', top: Math.round(box.top) }
  })
  expect(card.text).toMatch(/^Oshxona \d+/)

  await page.getByText(card.text, { exact: true }).click()
  await expect(page.getByRole('button', { name: 'Menyudan qidirish' })).toBeVisible()
  // A page that is opened starts at its top, not in the middle where the list was
  expect(await scrollY(page)).toBe(0)

  await goBack()
  await expect(page.getByText(card.text, { exact: true })).toBeInViewport()
  await expect.poll(() => scrollY(page)).toBe(left)
}

/** Gives the fake's store a menu longer than a few screens. */
export function giveLongMenu(api: FakeApi, count = 40): void {
  const plain = api.products[1]
  for (let i = 0; i < count; i++) {
    const id = 500 + i
    api.products.push({
      ...plain,
      id,
      uuid: `a000${id}0-0000-4000-8000-000000000000`,
      name: `Taom ${i}`,
      variants: plain.variants?.map((variant) => ({ ...variant, id, uuid: `b000${id}0-0000-4000-8000-000000000000`, product_id: id })),
    })
  }
}

/** A store's menu, scrolled down -> another page -> back: the menu is read again, and still the same place. */
export async function storeMenuKeepsItsPlace(page: Page, api: FakeApi, goBack: () => Promise<unknown>): Promise<void> {
  const dish = page.getByRole('heading', { name: 'Taom 20', exact: true })
  await expect(dish).toBeAttached()
  await page.getByRole('button', { name: "Qo'shish: Cola" }).click()
  const left = await scrollDownTo(page, 1500)
  await pause(page)
  await page.getByTestId('cart-bar').getByRole('link').click()
  await expect(page.getByRole('heading', { name: 'Savat', level: 1 })).toBeVisible()
  await page.waitForLoadState('networkidle')
  expect(await scrollY(page)).toBe(0)
  const reads = api.callsTo('GET', '/catalog').length
  await goBack()
  await expect(dish).toBeAttached()
  await expect.poll(() => scrollY(page)).toBe(left)
  await expect.poll(() => api.callsTo('GET', '/catalog').length).toBeGreaterThan(reads)
}
