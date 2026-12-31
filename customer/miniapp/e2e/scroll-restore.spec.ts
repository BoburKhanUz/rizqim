import { expect, test } from './fixtures'
import { giveLongMenu, listManyStores, scrollDownTo, scrollY, storeMenuKeepsItsPlace, storesListKeepsItsPlace } from './scrollRestoreFlow'

// C1-W3 (both builds; the installed app's half is e2e/app/shell.spec.ts): coming back to a list shows the place it was
// left at, a page that is opened starts at its top, and a tab opened from the bar is where it was left.

test('back from a store: the list of stores is where it was left', async ({ page, api }) => {
  listManyStores(api)
  await page.goto('/')
  await page.getByRole('link', { name: "Barchasini ko'rish" }).click()
  await expect(page.getByText('Oshxona 3', { exact: true })).toBeVisible()
  await storesListKeepsItsPlace(page, () => page.goBack())
})

test('back to a menu that has to be read again: the same dishes are on the screen', async ({ page, api }) => {
  giveLongMenu(api)
  await page.goto(`/store/${api.store.uuid}`)
  await storeMenuKeepsItsPlace(page, api, () => page.goBack())
})

test('a tab opened from the bar is where it was left', async ({ page, api }) => {
  void api
  await page.goto('/')
  await expect(page.getByRole('heading', { name: 'Lavash' })).toBeVisible()
  const left = await scrollDownTo(page, 200)
  const nav = page.getByTestId('bottom-dock').getByRole('navigation')
  await nav.getByRole('link', { name: 'Profil' }).click()
  await expect(page.getByRole('heading', { name: 'Ali Valiyev' }).first()).toBeVisible()
  expect(await scrollY(page)).toBe(0)
  await nav.getByRole('link', { name: 'Bosh sahifa' }).click()
  await expect(page.getByRole('heading', { name: 'Lavash' })).toBeVisible()
  await expect.poll(() => scrollY(page)).toBe(left)
})

test('the Telegram build has no pull to refresh: pulling down at the top asks the server for nothing', async ({ page, api }) => {
  await page.addInitScript(() => {
    const names: string[] = []
    ;(window as unknown as { __touch: string[] }).__touch = names
    const add = document.addEventListener.bind(document)
    document.addEventListener = ((type: string, ...rest: unknown[]) => {
      if (type === 'touchmove') names.push(type)
      return (add as (...args: unknown[]) => void)(type, ...rest)
    }) as typeof document.addEventListener
  })
  await page.goto('/')
  await expect(page.getByRole('heading', { name: 'Lavash' })).toBeVisible()
  await page.waitForLoadState('networkidle')
  const before = api.callsTo('GET', '/catalog').length

  const cdp = await page.context().newCDPSession(page)
  const touch = (type: 'touchStart' | 'touchMove' | 'touchEnd', y?: number) =>
    cdp.send('Input.dispatchTouchEvent', { type, touchPoints: y === undefined ? [] : [{ x: 200, y }] })
  await touch('touchStart', 120)
  for (let y = 140; y <= 560; y += 30) await touch('touchMove', y)
  await touch('touchEnd')
  await page.waitForTimeout(500)

  expect(api.callsTo('GET', '/catalog')).toHaveLength(before)
  await expect(page.getByTestId('pull-indicator')).toHaveCount(0)
  expect(await page.evaluate(() => (window as unknown as { __touch: string[] }).__touch)).toEqual([])
})
