import type { Page } from '@playwright/test'
import {
  buttonCoversTheBottom, chipsKeepOffTheEdges, farRowsAreNotDrawn, listComesInItsPlace, makeBigShop, nothingJumped, openDishSheet, picturesDone, servePictures, slowApi, unreadable, watchShifts,
} from '../catalogFlow'
import { scrollDownTo, scrollY } from '../scrollRestoreFlow'
import { expect, test as base } from './sessionServer'

// C1-W4: the catalogue screens of the installed app: a slow network, the dish sheet (back, swipe, its button), the
// search keyboard, chips, long lists, one language, a screen reader.
//
// APP_SHOTS_DIR=<dir> also saves screenshots there.

// Somebody is signed in when the app opens
const test = base.extend<{ app: void }>({
  app: [async ({ api, session }, use) => {
    session.hold({ ...api.user, phone_verified_at: new Date().toISOString() }, 24 * 60)
    await use()
  }, { auto: true }],
})
test.use({ locale: 'uz-UZ' })

const pathOf = (page: Page) => new URL(page.url()).pathname

test.describe('on a slow network nothing jumps', () => {
  test.beforeEach(async ({ page, api }) => {
    makeBigShop(api)
    await watchShifts(page)
    await servePictures(page, 900)
    await slowApi(page, 700)
  })

  test('home', async ({ page }) => {
    await page.goto('/')
    // The first frame of the page is its skeleton, not an empty screen
    await expect(page.locator('[aria-busy="true"] .animate-pulse').first()).toBeVisible()
    await expect(page.getByRole('heading', { name: 'Lavash', exact: true })).toBeVisible()
    await nothingJumped(page)
  })

  test('the stores', async ({ page }) => {
    await page.goto('/stores')
    await listComesInItsPlace(page)
    await nothingJumped(page)
  })

  test('a category opened from the home page', async ({ page }) => {
    await page.goto('/')
    await page.getByRole('link', { name: 'Fast food', exact: true }).click()
    await expect(page).toHaveURL(/category/)
    // Its name and its chips are there before its dishes
    await expect(page.getByRole('button', { name: 'Ichimliklar' })).toBeVisible()
    await listComesInItsPlace(page)
    await expect(page.getByRole('heading', { level: 1, name: 'Fast food' })).toBeVisible()
    await nothingJumped(page)
  })

  test('a store', async ({ page, api }) => {
    await page.goto(`/store/${api.store.uuid}`)
    await expect(page.getByRole('heading', { name: 'Lavash', exact: true })).toBeVisible()
    await nothingJumped(page)
  })
})

test.describe('the dish sheet', () => {
  test('the system back closes the sheet, not the page, which stays where it was', async ({ page, api, native }) => {
    makeBigShop(api)
    await page.goto('/')
    await expect(page.getByRole('heading', { name: 'Lavash', exact: true })).toBeVisible()
    const burger = page.getByRole('article').filter({ has: page.getByRole('heading', { name: 'Burger', exact: true }) })
    await burger.scrollIntoViewIfNeeded()
    const place = await scrollY(page)
    await burger.getByRole('button', { name: "Savatga qo'shish" }).click()
    await expect(page.getByRole('dialog', { name: 'Burger' })).toBeVisible()

    await native.back()
    await expect(page.getByRole('dialog')).toHaveCount(0)
    expect(pathOf(page)).toBe('/')
    expect(await native.callsTo('toBackground')).toHaveLength(0)
    expect(await scrollY(page)).toBe(place)
  })

  // A real finger, as the browser itself gets it
  async function finger(page: Page) {
    const cdp = await page.context().newCDPSession(page)
    const touch = (type: 'touchStart' | 'touchMove' | 'touchEnd', y?: number) => cdp.send('Input.dispatchTouchEvent', { type, touchPoints: y === undefined ? [] : [{ x: 180, y }] })
    return async (from: number, to: number, pause = 25) => {
      await touch('touchStart', from)
      const step = to > from ? 12 : -12
      for (let y = from + step; step > 0 ? y <= to : y >= to; y += step) {
        await touch('touchMove', y)
        await page.waitForTimeout(pause)
      }
      // It rests before it leaves: how fast it was does not count
      await page.waitForTimeout(150)
      return () => touch('touchEnd')
    }
  }

  test('swiped down it closes; a short pull lets it back', async ({ page, api }) => {
    const sheet = await openDishSheet(page, api)
    const top = (await sheet.boundingBox())!.y
    const drag = await finger(page)

    const lift = await drag(top + 60, top + 120)
    // It goes with the finger
    expect((await sheet.boundingBox())!.y).toBeGreaterThan(top + 40)
    await lift()
    await expect.poll(async () => (await sheet.boundingBox())!.y).toBe(top)

    await (await drag(top + 60, top + 260))()
    await expect(sheet).toHaveCount(0)
    expect(pathOf(page)).toBe(`/store/${api.store.uuid}`)
    // Nothing was put into the cart by it
    await expect(page.getByRole('link', { name: /^Savat, \d+ ta taom/ })).toHaveCount(0)
  })

  test('a sheet that is scrolled down is scrolled, not closed', async ({ page, api }) => {
    await page.setViewportSize({ width: 360, height: 480 })
    const sheet = await openDishSheet(page, api)
    const box = (await sheet.boundingBox())!
    const drag = await finger(page)
    const scrolled = () => sheet.evaluate((panel) => panel.scrollTop)

    await (await drag(box.y + 330, box.y + 90))()
    await expect.poll(scrolled).toBeGreaterThan(100)
    const before = await scrolled()
    await (await drag(box.y + 90, box.y + 250))()
    await expect.poll(scrolled).toBeLessThan(before)
    await expect(sheet).toBeVisible()
    expect((await sheet.boundingBox())!.y).toBe(box.y)
  })

  test('the strip under its pinned button shows nothing of what is scrolled', async ({ page, api }) => {
    await page.setViewportSize({ width: 360, height: 480 })
    const sheet = await openDishSheet(page, api)
    await buttonCoversTheBottom(page, sheet, 0)
    await buttonCoversTheBottom(page, sheet, 24)
  })
})

test('the "Search" key puts the keyboard away and keeps what was found', async ({ page, native }) => {
  await page.goto('/')
  const field = page.getByPlaceholder('Taom yoki restoran qidirish')
  await expect(field).toHaveAttribute('enterkeyhint', 'search')
  await field.click()
  await native.keyboard(300)
  await expect(page.getByTestId('bottom-dock').getByRole('navigation')).toHaveCount(0)
  await field.fill('qazi')
  await field.press('Enter')
  await expect(field).not.toBeFocused()
  await native.keyboard(0)
  await expect(page.getByTestId('bottom-dock').getByRole('navigation')).toBeVisible()
  await expect(field).toHaveValue('qazi')
  await expect(page.getByRole('heading', { name: 'Qazi' })).toBeVisible()
  await expect(page.getByRole('heading', { name: 'Lavash', exact: true })).toHaveCount(0)
})

test('the filter chips keep 16px off the edges', async ({ page, api }) => {
  makeBigShop(api)
  await page.goto('/category/1')
  await chipsKeepOffTheEdges(page, 'Ichimliklar')
  await page.goto(`/store/${api.store.uuid}`)
  await page.getByRole('button', { name: 'Fast food', exact: true }).click()
  await chipsKeepOffTheEdges(page, 'Ichimliklar')
})

test('long lists draw what is near the screen, and back from a store the dishes are where they were', async ({ page, api, native }) => {
  makeBigShop(api)
  await page.goto('/category/1')
  await farRowsAreNotDrawn(page.getByRole('article'))

  await page.goto('/category/1')
  await expect(page.getByRole('article').first()).toBeVisible()
  const place = await scrollDownTo(page, 2000)
  // A dish whose name is in the middle of the screen: which one it is depends on the font's height
  await page.evaluate(() => [...document.querySelectorAll<HTMLElement>('article h3 button')].find((name) => {
    const { top, bottom } = name.getBoundingClientRect()
    return top > innerHeight / 4 && bottom < innerHeight * 3 / 4
  })!.click())
  await expect(page.getByRole('button', { name: 'Menyudan qidirish' })).toBeVisible()
  await native.back()
  await expect(page.getByRole('article').first()).toBeAttached()
  await expect.poll(() => scrollY(page)).toBe(place)
})

test.describe('one language', () => {
  const SCREENS = ['/', '/stores', '/stores/ranking', '/category/1', '/store']
  for (const [locale, foreign] of [['en-US', /\p{Script=Cyrillic}|qo'sh|ko'r|oshxona|restoran|buyurtma|taom/iu], ['uz-UZ', /\p{Script=Cyrillic}/u], ['ru-RU', /qo'sh|ko'r|oshxona|restoran|buyurtma|taom/iu]] as const) {
    test.describe(locale, () => {
      test.use({ locale })
      test('no other language is mixed in, on the screens and in what is read aloud', async ({ page, api }) => {
        // The store wrote its own words in English here: whatever else is on the screen is the app's
        api.products.splice(3)
        api.products.forEach((product, i) => Object.assign(product, { name: `Dish ${i}`, modifier_groups: product.modifier_groups?.map((group) => ({ ...group, name: `Group ${group.id}`, modifiers: group.modifiers.map((modifier) => ({ ...modifier, name: `Choice ${modifier.id}` })) })) }))
        // Not the bottom bar: its own name is another row's (C1-W3)
        const said = () => page.evaluate(() => [document.body.innerText, ...[...document.querySelectorAll('[aria-label], [title], [placeholder]')].filter((element) => !element.closest('nav')).flatMap((element) => ['aria-label', 'title', 'placeholder'].map((name) => element.getAttribute(name) ?? ''))].join('\n'))
        for (const screen of SCREENS) {
          await page.goto(screen === '/store' ? `/store/${api.store.uuid}` : screen)
          await expect(page.getByRole('heading', { level: 1 })).toBeVisible()
          await expect(page.locator('[aria-busy="true"]')).toHaveCount(0)
          expect.soft((await said()).split('\n').filter((line) => foreign.test(line)), screen).toEqual([])
        }
        await page.locator('button[aria-label$=": Dish 2"]').click()
        await expect(page.getByRole('dialog')).toBeVisible()
        expect((await said()).split('\n').filter((line) => foreign.test(line)), 'the dish sheet').toEqual([])
      })
    })
  }
})

for (const colorScheme of ['light', 'dark'] as const) {
  test(`the catalogue can be read aloud, ${colorScheme}`, async ({ page, api }) => {
    await page.emulateMedia({ colorScheme })
    makeBigShop(api)
    await servePictures(page)
    for (const path of ['/', '/stores', '/stores/ranking', '/category/1', `/store/${api.store.uuid}`]) {
      await page.goto(path)
      await expect(page.getByRole('heading', { level: 1 })).toBeVisible()
      await expect(page.locator('[aria-busy="true"]')).toHaveCount(0)
      expect.soft(await unreadable(page), path).toEqual([])
    }
    await page.getByRole('link', { name: /^Fikrlar/ }).click()
    await expect(page.getByTestId('seller-info')).toBeVisible()
    expect.soft(await unreadable(page), 'reviews').toEqual([])
    await openDishSheet(page, api)
    expect(await unreadable(page), 'the dish sheet').toEqual([])
  })
}

// The pictures a person looks at (APP_SHOTS_DIR), and what a program can say about them: with Android's larger text the
// pages are as wide as the screen, light and dark
for (const [width, height, scale] of [[360, 640, 1.3], [412, 860, 1]] as const) {
  for (const colorScheme of ['light', 'dark'] as const) {
    test.describe(`at ${width}x${height}, text x${scale}, ${colorScheme}`, () => {
      test.use({ viewport: { width, height }, colorScheme })

      test('the pages fit the screen', async ({ page, api }) => {
        makeBigShop(api)
        await servePictures(page)
        const check = async (name: string) => {
          await picturesDone(page)
          if (process.env.APP_SHOTS_DIR) await page.screenshot({ path: `${process.env.APP_SHOTS_DIR}/${width}-${colorScheme}-${name}.png` })
          expect.soft(await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth), name).toBe(0)
        }
        const enlarge = () => page.evaluate((factor) => {
          const root = document.documentElement
          const sizes = new Set<string>()
          const visit = (rules: CSSRuleList) => {
            for (const rule of rules) {
              if (rule instanceof CSSStyleRule) for (const property of rule.style) if (/^--text-[\w-]+$/.test(property) && !property.endsWith('line-height')) sizes.add(property)
              if ('cssRules' in rule) visit((rule as CSSGroupingRule).cssRules)
            }
          }
          for (const sheet of document.styleSheets) visit(sheet.cssRules)
          const now = getComputedStyle(root)
          for (const [property, value] of [...sizes].map((size) => [size, now.getPropertyValue(size)])) root.style.setProperty(property, `calc(${value} * ${factor})`)
          return sizes.size
        }, scale)

        for (const [name, path] of [['home', '/'], ['stores', '/stores'], ['ranking', '/stores/ranking'], ['category', '/category/1'], ['store', `/store/${api.store.uuid}`]]) {
          await page.goto(path)
          await expect(page.getByRole('heading', { level: 1 })).toBeVisible()
          await expect(page.locator('[aria-busy="true"]')).toHaveCount(0)
          expect(await enlarge()).toBeGreaterThan(3)
          await check(name)
        }
        await scrollDownTo(page, 400)
        await check('store-menu')
        const sheet = await openDishSheet(page, api)
        await enlarge()
        await check('sheet')
        await sheet.evaluate((panel) => panel.scrollTo(0, 120))
        await check('sheet-scrolled')
      })
    })
  }
}
