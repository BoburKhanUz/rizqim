import type { Locator, Page, Route } from '@playwright/test'
import type { FakeApi } from '../fakeApi'
import { giveLongMenu, listManyStores, storeMenuKeepsItsPlace, storesListKeepsItsPlace } from '../scrollRestoreFlow'
import { APP_API_ORIGIN } from './fixtures'
import { pause } from '../cartFlow'
import { expect, test as base } from './sessionServer'

// C1-W3: how the installed app behaves as an app: the system back, the kept place in a list, pull to refresh, no
// connection, coming back from the background, the keyboard, the size of what is tapped, larger text.
//
// APP_SHOTS_DIR=<dir> also saves screenshots there.

// Somebody is signed in when the app opens, for a day (one test lets time pass)
const test = base.extend<{ app: void }>({
  app: [async ({ api, session }, use) => {
    session.hold({ ...api.user, phone_verified_at: new Date().toISOString() }, 24 * 60)
    const handle = api.handle.bind(api)
    // The shared fake knows no complaints and no ranking
    api.handle = (...args) =>
      args[0] === 'GET' && (args[1] === '/complaints' || args[1] === '/stores/ranking') ? { status: 200, body: { success: true, data: [] } } : handle(...args)
    await use()
  }, { auto: true }],
})

// The app speaks the phone's language (e2e/app/gate.spec.ts)
test.use({ locale: 'uz-UZ' })

const tab = (page: Page, name: string): Locator => page.getByTestId('bottom-dock').getByRole('navigation').getByRole('link', { name })
const pathOf = (page: Page) => new URL(page.url()).pathname
const strip = (page: Page) => page.getByTestId('offline-strip')

// The phone loses its connection: the API does not answer and the system says so. The app's own files are on the phone
// (context.setOffline would take them away too).
async function setOffline(page: Page, offline: boolean): Promise<void> {
  const api = `${APP_API_ORIGIN}/**`
  if (offline) await page.route(api, noAnswer)
  else await page.unroute(api, noAnswer)
  await page.evaluate((value) => {
    Object.defineProperty(navigator, 'onLine', { configurable: true, get: () => !value })
    window.dispatchEvent(new Event(value ? 'offline' : 'online'))
  }, offline)
}
const noAnswer = (route: Route) => route.abort('internetdisconnected')

async function shoot(page: Page, name: string): Promise<void> {
  const dir = process.env.APP_SHOTS_DIR
  if (!dir) return
  await page.evaluate(() => Promise.race([
    Promise.all(document.getAnimations().map((animation) => animation.finished.catch(() => null))),
    new Promise((resolve) => setTimeout(resolve, 700)),
  ]))
  await page.screenshot({ path: `${dir}/${name}.png` })
}

test.describe('the system back', () => {
  test('dialog, page, first tab, background: in this order', async ({ page, api, native }) => {
    api.addOrder({ status: 'new', payment_status: 'pending' })
    await page.goto('/')
    await expect(page.getByRole('heading', { name: 'Lavash' })).toBeVisible()
    await tab(page, 'Buyurtmalar').click()
    const cancel = page.getByRole('button', { name: /Bekor qilish/ })
    await page.getByRole('link', { name: /batafsil/ }).click()
    await pause(page)
    await cancel.click()
    await expect(page.getByRole('dialog')).toBeVisible()

    await native.back()
    await expect(page.getByRole('dialog')).toBeHidden()
    expect(pathOf(page)).toBe(`/orders/${api.orders[0].uuid}`)

    await native.back()
    await expect.poll(() => pathOf(page)).toBe('/orders')
    await native.back()
    await expect.poll(() => pathOf(page)).toBe('/')
    expect(await native.callsTo('toBackground')).toHaveLength(0)

    await native.back()
    expect(await native.callsTo('toBackground')).toHaveLength(1)
    expect(pathOf(page)).toBe('/')
  })

  test('a store opened from the catalog: its dish, then the store, then the catalog', async ({ page, api, native }) => {
    await page.goto('/')
    await page.getByRole('heading', { name: 'Evos', level: 3 }).click()
    await expect(page.getByRole('button', { name: 'Menyudan qidirish' })).toBeVisible()
    await page.getByRole('button', { name: "Qo'shish: Burger" }).click()
    const sheet = page.getByRole('dialog', { name: 'Burger' })
    await expect(sheet).toBeVisible()
    await native.back()
    await expect(sheet).toBeHidden()
    expect(pathOf(page)).toBe(`/store/${api.store.uuid}`)
    await native.back()
    await expect.poll(() => pathOf(page)).toBe('/')
  })

  test('from any tab one press is the first tab, whatever tabs were opened before it', async ({ page, native }) => {
    await page.goto('/')
    await tab(page, 'Buyurtmalar').click()
    await tab(page, 'Profil').click()
    await expect.poll(() => pathOf(page)).toBe('/profile')
    await native.back()
    await expect.poll(() => pathOf(page)).toBe('/')
    await native.back()
    expect(await native.callsTo('toBackground')).toHaveLength(1)
  })

  test('a page opened from a link, with nothing before it, goes to the first tab', async ({ page, api, native }) => {
    await page.goto(`/store/${api.store.uuid}`)
    await expect(page.getByRole('button', { name: 'Menyudan qidirish' })).toBeVisible()
    await native.back()
    await expect.poll(() => pathOf(page)).toBe('/')
  })
})

test.describe('the place in a list', () => {
  test('back from a store: the list of stores is where it was left', async ({ page, api, native }) => {
    listManyStores(api)
    await page.goto('/')
    await page.getByRole('link', { name: 'Hammasi' }).click()
    await expect(page.getByText('Oshxona 3', { exact: true })).toBeVisible()
    await storesListKeepsItsPlace(page, () => native.back())
  })

  test('back to a menu that has to be read again', async ({ page, api }) => {
    giveLongMenu(api)
    await page.goto(`/store/${api.store.uuid}`)
    await storeMenuKeepsItsPlace(page, api, () => page.goBack())
  })
})

test.describe('pull to refresh', () => {
  async function finger(page: Page) {
    const cdp = await page.context().newCDPSession(page)
    const touch = (type: 'touchStart' | 'touchMove' | 'touchEnd', y?: number) =>
      cdp.send('Input.dispatchTouchEvent', { type, touchPoints: y === undefined ? [] : [{ x: 200, y }] })
    return {
      async pull(to: number, from = 150) {
        await touch('touchStart', from)
        for (let y = from + 15; y <= to; y += 15) await touch('touchMove', y)
      },
      release: () => touch('touchEnd'),
    }
  }

  test('pulled far enough, the orders are read again; a short pull asks for nothing', async ({ page, api }) => {
    api.addOrder({ status: 'new' })
    await page.goto('/orders')
    await expect(page.getByText(`#${api.orders[0].short_code}`, { exact: true })).toBeVisible()
    await page.waitForLoadState('networkidle')
    const indicator = page.getByTestId('pull-indicator')
    await expect(indicator).toBeHidden()
    const reads = () => api.callsTo('GET', '/orders').length
    const before = reads()
    const hand = await finger(page)

    await hand.pull(210)
    await hand.release()
    await expect(indicator).toHaveAttribute('data-pull', 'idle')
    expect(reads()).toBe(before)

    await hand.pull(400)
    await expect(indicator).toHaveAttribute('data-pull', 'ready')
    await expect(indicator).toBeInViewport({ ratio: 1 })
    await shoot(page, 'pull-ready')
    await hand.release()
    await expect(indicator).toHaveAttribute('data-pull', 'refreshing')
    await expect.poll(reads).toBeGreaterThan(before)
    await expect(indicator).toHaveAttribute('data-pull', 'idle')
    await expect(indicator).toBeHidden()
  })

  test('with reduced motion the circle does not slide by itself', async ({ page }) => {
    await page.emulateMedia({ reducedMotion: 'reduce' })
    await page.goto('/orders')
    // The shared styles cut every transition to nothing (packages/ts/ui/src/styles.css); a spinner may turn
    const seconds = await page.getByTestId('pull-indicator').evaluate((element) =>
      [element, element.children[0]].flatMap((part) => getComputedStyle(part).transitionDuration.split(',').map(parseFloat)))
    expect(Math.max(...seconds)).toBeLessThan(0.001)
  })

  test('there is none where it has no use, nor over an open dialog', async ({ page, api }) => {
    api.addOrder({ status: 'new', payment_status: 'pending' })
    await page.goto('/orders')
    await page.getByRole('link', { name: /batafsil/ }).click()
    await pause(page)
    await page.getByRole('button', { name: /Bekor qilish/ }).click()
    await expect(page.getByRole('dialog')).toBeVisible()
    const hand = await finger(page)
    await hand.pull(400)
    await expect(page.getByTestId('pull-indicator')).toHaveAttribute('data-pull', 'idle')
    await hand.release()

    await page.goto('/profile')
    await expect(page.getByRole('heading', { name: 'Ali Valiyev' }).first()).toBeVisible()
    await hand.pull(400)
    await expect(page.getByTestId('pull-indicator')).toHaveAttribute('data-pull', 'idle')
    await hand.release()
  })
})

test.describe('no connection', () => {
  test('a line says so, the page stays, what writes is off; all of it is back with the connection', async ({ page, api }) => {
    api.addOrder({ status: 'new', payment_status: 'pending' })
    await page.goto('/orders')
    await page.getByRole('link', { name: /batafsil/ }).click()
    const cancel = page.getByRole('button', { name: /Bekor qilish/ })
    await expect(cancel).toBeEnabled()
    const title = page.getByRole('heading', { level: 1 })
    const top = (await title.boundingBox())!.y

    await setOffline(page, true)
    await expect(strip(page)).toBeVisible()
    await expect(strip(page)).toHaveText("Aloqa yo'q. Oxirgi ma'lumot ko'rsatilmoqda")
    await expect(title).toContainText(`#${api.orders[0].short_code}`)
    await expect(cancel).toBeDisabled()
    // The line takes its own room and covers nothing
    const line = (await strip(page).boundingBox())!
    expect((await title.boundingBox())!.y).toBeGreaterThanOrEqual(line.y + line.height)
    await shoot(page, 'offline-orders')
    // The other pages open too
    await tab(page, 'Profil').click()
    await expect(page.getByRole('heading', { name: 'Ali Valiyev' }).first()).toBeVisible()
    await tab(page, 'Buyurtmalar').click()

    await setOffline(page, false)
    await expect(strip(page)).toHaveCount(0)
    await page.getByRole('link', { name: /batafsil/ }).click()
    await expect(cancel).toBeEnabled()
    expect((await title.boundingBox())!.y).toBe(top)
  })

  test('an order cannot be placed, the cart keeps what is in it', async ({ page }) => {
    await page.goto('/')
    await page.getByRole('heading', { name: 'Evos', level: 3 }).click()
    await page.getByRole('listitem').filter({ has: page.getByRole('heading', { name: 'Lavash', exact: true }) }).getByRole('button', { name: /^Qo'shish/ }).click()
    await pause(page)
    await page.getByRole('link', { name: /^Savat, \d+ ta taom/ }).click()
    await page.getByRole('button', { name: /Olib ketish/ }).click()
    const order = page.getByRole('button', { name: /^Buyurtma berish/ })
    await expect(order).toBeEnabled()
    await setOffline(page, true)
    await expect(strip(page)).toBeVisible()
    await expect(page.getByText('Lavash', { exact: true })).toBeVisible()
    await expect(order).toBeDisabled()
    await shoot(page, 'offline-cart')
    await setOffline(page, false)
    await expect(order).toBeEnabled()
  })
})

test('back from the background: orders at once, the menu after six minutes and not after two', async ({ page, api }) => {
  await page.clock.install()
  api.addOrder({ status: 'new' })
  await page.goto('/orders')
  await expect(page.getByText(`#${api.orders[0].short_code}`, { exact: true })).toBeVisible()
  const reads = (path: string) => api.callsTo('GET', path).length
  const setHidden = (hidden: boolean) => page.evaluate((value) => {
    Object.defineProperty(document, 'visibilityState', { configurable: true, get: () => (value ? 'hidden' : 'visible') })
    Object.defineProperty(document, 'hidden', { configurable: true, get: () => value })
    document.dispatchEvent(new Event('visibilitychange'))
  }, hidden)
  const away = async (minutes: number) => {
    await setHidden(true)
    // As the system does with a page nobody sees: time passes, its timers do not run
    await page.clock.setSystemTime(await page.evaluate((ms) => Date.now() + ms, minutes * 60_000))
    await setHidden(false)
  }

  let orders = reads('/orders')
  await away(2)
  await expect.poll(() => reads('/orders')).toBeGreaterThan(orders)

  await page.goto(`/store/${api.store.uuid}`)
  await expect(page.getByRole('heading', { name: 'Burger', exact: true })).toBeVisible()
  const menus = reads('/catalog')
  await away(2)
  await page.waitForTimeout(300)
  expect(reads('/catalog')).toBe(menus)
  await away(6)
  await expect.poll(() => reads('/catalog')).toBeGreaterThan(menus)
  // Read behind the menu that is on the screen
  await expect(page.getByRole('heading', { name: 'Burger', exact: true })).toBeVisible()

  // A store's page has no tabs
  await page.getByRole('button', { name: 'Orqaga' }).click()
  orders = reads('/orders')
  await pause(page)
  await tab(page, 'Buyurtmalar').click()
  await expect.poll(() => reads('/orders')).toBeGreaterThan(orders)
})

test.describe('the bottom panel', () => {
  test('is solid, and steps aside for the keyboard', async ({ page, native }) => {
    await page.goto('/')
    const nav = page.getByTestId('bottom-dock').getByRole('navigation')
    await expect(nav).toBeVisible()
    const look = await nav.evaluate((element) => {
      const style = getComputedStyle(element)
      return { blur: style.backdropFilter, colour: style.backgroundColor }
    })
    expect(look.blur).toBe('none')
    expect(look.colour).toMatch(/^rgb\(/) // no alpha

    await native.keyboard(300)
    await expect(nav).toHaveCount(0)
    await native.keyboard(0)
    await expect(nav).toBeVisible()
  })

  test('the phone makes the page smaller for the keyboard: the same, and the field stays in sight', async ({ page }) => {
    await page.setViewportSize({ width: 360, height: 640 })
    await page.goto('/complaints')
    const nav = page.getByTestId('bottom-dock').getByRole('navigation')
    const field = page.locator('textarea').first()
    await field.click()
    await expect(nav).toBeVisible()
    await page.setViewportSize({ width: 360, height: 360 })
    await expect(nav).toHaveCount(0)
    await expect(field).toBeFocused()
    await expect(field).toBeInViewport({ ratio: 0.9 })
    await shoot(page, 'keyboard')
    await page.setViewportSize({ width: 360, height: 640 })
    await expect(nav).toBeVisible()
  })

  test('nothing flashes blue under a finger, and the page does not bounce', async ({ page }) => {
    await page.goto('/')
    await expect(tab(page, 'Profil')).toBeVisible()
    const styles = await page.evaluate(() => ({
      tap: [...document.querySelectorAll('a, button, input')].map((element) => getComputedStyle(element).getPropertyValue('-webkit-tap-highlight-color')),
      overscroll: getComputedStyle(document.documentElement).overscrollBehaviorY,
    }))
    expect(new Set(styles.tap)).toEqual(new Set(['rgba(0, 0, 0, 0)']))
    expect(styles.overscroll).toBe('none')
  })
})

// The customer's pages, each with something on it
const PAGES: [name: string, open: (page: Page, api: FakeApi) => Promise<unknown>][] = [
  ['catalog', async (page) => {
    await page.goto('/')
    await expect(page.getByRole('heading', { name: 'Lavash' })).toBeVisible()
  }],
  ['stores', async (page) => {
    await page.goto('/stores')
    await expect(page.getByText('Evos').first()).toBeVisible()
  }],
  ['ranking', async (page) => {
    await page.goto('/stores/ranking')
    await expect(page.getByRole('heading', { level: 1 })).toBeVisible()
  }],
  ['store', async (page, api) => {
    await page.goto(`/store/${api.store.uuid}`)
    await expect(page.getByRole('heading', { name: 'Burger', exact: true })).toBeVisible()
  }],
  ['dish', async (page, api) => {
    await page.goto(`/store/${api.store.uuid}`)
    await page.getByRole('button', { name: "Qo'shish: Burger" }).click()
    await expect(page.getByRole('dialog', { name: 'Burger' })).toBeVisible()
  }],
  ['cart', async (page, api) => {
    await page.goto(`/store/${api.store.uuid}`)
    await page.getByRole('listitem').filter({ has: page.getByRole('heading', { name: 'Lavash', exact: true }) }).getByRole('button', { name: /^Qo'shish/ }).click()
    await pause(page)
    await page.getByRole('link', { name: /^Savat, \d+ ta taom/ }).click()
    await expect(page.getByText('Lavash', { exact: true })).toBeVisible()
  }],
  ['orders', async (page, api) => {
    api.addOrder({ status: 'new', payment_status: 'pending' })
    api.addOrder({ status: 'delivered', payment_status: 'paid' })
    await page.goto('/orders')
    await page.getByRole('link', { name: /batafsil/ }).first().click()
    await expect(page.getByRole('button', { name: /Bekor qilish/ })).toBeVisible()
  }],
  ['notifications', async (page) => {
    await page.goto('/notifications')
    await expect(page.getByRole('heading', { level: 1 })).toBeVisible()
  }],
  ['profile', async (page) => {
    await page.goto('/profile')
    await expect(page.getByRole('heading', { name: 'Ali Valiyev' }).first()).toBeVisible()
  }],
  ...(['info', 'addresses', 'addresses/new', 'invite', 'settings', 'phone'] as const).map((path): [string, (page: Page) => Promise<unknown>] => [`profile-${path.replace('/', '-')}`, async (page) => {
    await page.goto(`/profile/${path}`)
    await expect(page.getByRole('heading', { level: 1 })).toBeVisible()
  }]),
  ['rate', async (page, api) => {
    const order = api.addOrder({ status: 'delivered', payment_status: 'paid' })
    await page.goto(`/orders/${order.uuid}/rate`)
    await expect(page.getByRole('textbox')).toBeVisible()
  }],
  ['complaints', async (page) => {
    await page.goto('/complaints')
    await expect(page.getByRole('heading', { level: 1 })).toBeVisible()
  }],
]

for (const [width, height] of [[360, 640], [412, 860]] as const) {
  test.describe(`at ${width}x${height}`, () => {
    test.use({ viewport: { width, height } })

    for (const [name, open] of PAGES) {
      test(`${name}: everything tapped is at least 44x44, and larger text keeps the page as wide as the screen`, async ({ page, api }) => {
        await open(page, api)
        await page.waitForLoadState('networkidle')
        await shoot(page, `${width}-${name}`)

        // The area a finger can hit: the element's own box, its ::after laid over more than it (a whole card, .tap-area)
        // or the label around a small input. Not counted: the map's own credits, and the two links inside the first-launch sentence about the
        // terms, a line apart from each other (the same documents are full rows of the profile).
        const small = await page.evaluate(() => {
          const dialog = document.querySelector('[role="dialog"]')
          const found: string[] = []
          for (const element of (dialog ?? document).querySelectorAll<HTMLElement>('a[href], button, input, select, textarea, [role="button"], [role="tab"], [role="radio"]')) {
            const style = getComputedStyle(element)
            const target = element.matches('input') ? (element.closest('label') ?? element) : element
            const own = target.getBoundingClientRect()
            const over = getComputedStyle(target, '::after')
            const laid = over.position === 'absolute' ? { width: parseFloat(over.width) || 0, height: parseFloat(over.height) || 0 } : { width: 0, height: 0 }
            const box = { width: Math.max(own.width, laid.width), height: Math.max(own.height, laid.height) }
            if (style.visibility === 'hidden' || box.width === 0 || box.height === 0 || element.closest('.leaflet-control-attribution, .sr-only, [aria-hidden="true"], [data-testid="consent-notice"] p')) continue
            if (box.width < 43.5 || box.height < 43.5) found.push(`${element.tagName} "${(element.getAttribute('aria-label') ?? element.innerText ?? '').slice(0, 40)}" ${Math.round(box.width)}x${Math.round(box.height)}`)
          }
          return found
        })
        expect.soft(small).toEqual([])

        // Android's larger text: every text size of the page grows by 30%
        await page.evaluate(() => {
          const root = document.documentElement
          const sizes = new Set<string>()
          for (const sheet of document.styleSheets) {
            const visit = (rules: CSSRuleList) => {
              for (const rule of rules) {
                if (rule instanceof CSSStyleRule) for (const property of rule.style) if (/^--text-[a-z0-9]+$/.test(property)) sizes.add(property)
                if ('cssRules' in rule) visit((rule as CSSGroupingRule).cssRules)
              }
            }
            visit(sheet.cssRules)
          }
          if (sizes.size === 0) throw new Error('no text sizes found')
          const now = getComputedStyle(root)
          for (const [property, value] of [...sizes].map((size) => [size, now.getPropertyValue(size)])) root.style.setProperty(property, `calc(${value} * 1.3)`)
        })
        await shoot(page, `${width}-${name}-large`)
        const wide = await page.evaluate(() => {
          const width = document.documentElement.clientWidth
          if (document.documentElement.scrollWidth <= width && document.body.scrollWidth <= width) return []
          return [...document.querySelectorAll('body *')].filter((element) => element.getBoundingClientRect().right > width + 1).slice(0, 8).map((element) => `${element.tagName}.${String(element.className).slice(0, 60)}`)
        })
        expect.soft(wide).toEqual([])
        expect.soft(await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth)).toBe(0)
      })
    }
  })
}
