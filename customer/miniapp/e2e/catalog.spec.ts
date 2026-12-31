import { expect, test } from './fixtures'
import {
  buttonCoversTheBottom, chipsKeepOffTheEdges, farRowsAreNotDrawn, listComesInItsPlace, makeBigShop, nothingJumped, openDishSheet, servePictures, slowApi, unreadable, watchShifts,
} from './catalogFlow'

// C1-W4 in the Telegram build: what the plan changes in both builds (the app's own part is e2e/app/catalog.spec.ts)

test.describe('on a slow network nothing jumps', () => {
  test.beforeEach(async ({ page, api }) => {
    makeBigShop(api)
    // As on a phone: Telegram draws the back arrow, so the header of a page is only as tall as its words
    await page.addInitScript(() => void Object.assign(window, { TelegramWebviewProxy: { postEvent: () => undefined } }))
    await watchShifts(page)
    await servePictures(page, 900)
    await slowApi(page, 700)
  })

  test('home', async ({ page }) => {
    await page.goto('/')
    await expect(page.getByRole('heading', { name: 'Lavash', exact: true })).toBeVisible()
    await nothingJumped(page)
  })

  test('the stores', async ({ page }) => {
    await page.goto('/stores')
    await listComesInItsPlace(page)
    await nothingJumped(page)
  })

  test('a category opened from the home page, and by its address', async ({ page }) => {
    await page.goto('/')
    await page.getByRole('link', { name: 'Fast food', exact: true }).click()
    await expect(page).toHaveURL(/category/)
    await listComesInItsPlace(page)
    await nothingJumped(page)
    await page.goto('/category/1')
    await expect(page.getByRole('article').first()).toBeVisible()
    await nothingJumped(page)
  })

  test('a store', async ({ page, api }) => {
    await page.goto(`/store/${api.store.uuid}`)
    await expect(page.getByRole('heading', { name: 'Lavash', exact: true })).toBeVisible()
    await nothingJumped(page)
  })
})

test('pictures: the small variant where the server made one, the icon where a picture does not load', async ({ page, api }) => {
  makeBigShop(api)
  const pictures = await servePictures(page)
  await page.goto('/')
  await expect(page.getByRole('link', { name: 'Milliy taomlar' }).getByTestId('category-drawing')).toBeVisible()
  await expect.poll(() => pictures.asked).toContain('dish1.png')
  // 64px on this screen of two device pixels: 160px is enough
  await expect.poll(() => pictures.asked).toContain('thumbs/category-sm.png')
  expect(pictures.asked).not.toContain('category.png')
})

test('the strip under the pinned button of the dish sheet shows nothing of what is scrolled', async ({ page, api }) => {
  await page.setViewportSize({ width: 360, height: 480 })
  const sheet = await openDishSheet(page, api)
  await buttonCoversTheBottom(page, sheet, 0)
  await buttonCoversTheBottom(page, sheet, 24)
})

test('the filter chips keep 16px off the edges', async ({ page, api }) => {
  makeBigShop(api)
  await page.goto('/category/1')
  await chipsKeepOffTheEdges(page, 'Ichimliklar')
  await page.goto(`/store/${api.store.uuid}`)
  await page.getByRole('button', { name: 'Fast food', exact: true }).click()
  await chipsKeepOffTheEdges(page, 'Ichimliklar')
})

test('long lists draw what is near the screen', async ({ page, api }) => {
  makeBigShop(api)
  await page.goto(`/store/${api.store.uuid}`)
  await farRowsAreNotDrawn(page.locator('section[aria-label] > ul > li'))
  await page.goto('/category/1')
  await farRowsAreNotDrawn(page.getByRole('article'))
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

// Staff keep their own colours on a shop page they open by its address: what is drawn on `soft` is still seen on their page
for (const colorScheme of ['light', 'dark'] as const) {
  test(`staff see the fields and tiles of a shop page, ${colorScheme}`, async ({ page, api }) => {
    await page.emulateMedia({ colorScheme })
    makeBigShop(api)
    await servePictures(page)
    api.signInAs('owner')
    // How far `soft`, as it is painted on the page, is from the page itself (a contrast of luminances)
    const step = () => page.evaluate(() => {
      const context = Object.assign(document.createElement('canvas'), { width: 1, height: 1 }).getContext('2d', { willReadFrequently: true })!
      const luminance = () => {
        const [r, g, b] = [...context.getImageData(0, 0, 1, 1).data].slice(0, 3).map((v) => (v / 255 <= 0.04045 ? v / 255 / 12.92 : ((v / 255 + 0.055) / 1.055) ** 2.4))
        return 0.2126 * r + 0.7152 * g + 0.0722 * b
      }
      const paint = (colour: string) => {
        context.fillStyle = colour
        context.fillRect(0, 0, 1, 1)
        return luminance()
      }
      const ground = paint(getComputedStyle(document.body).backgroundColor)
      const soft = paint(getComputedStyle(document.querySelector('input[enterkeyhint="search"]')!).backgroundColor)
      return (Math.max(ground, soft) + 0.05) / (Math.min(ground, soft) + 0.05)
    })
    await page.goto('/stores')
    await expect(page.getByPlaceholder('Restoranlarni qidirish')).toBeVisible()
    await expect(page.locator('html')).toHaveAttribute('data-look', 'staff')
    expect(await step()).toBeGreaterThan(1.08)
    for (const path of ['/stores', '/category/1', `/store/${api.store.uuid}`]) {
      await page.goto(path)
      await expect(page.getByRole('heading', { level: 1 })).toBeVisible()
      await expect(page.locator('[aria-busy="true"]')).toHaveCount(0)
      expect.soft(await unreadable(page), path).toEqual([])
    }
  })
}
