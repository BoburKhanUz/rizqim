import type { Page } from '@playwright/test'
import { REASONS, reason, story, uncompared } from '../src/components/daystory/storyFixtures'
import { unreadable } from './axe'
import { expect, openSignedIn, OWNER, test } from './fixtures'

// "Kechagi kun": from its card on the first page to the page and on to the full report of that day; on a phone and a
// computer, in both themes, in three languages, with the text twice as large. SHOTS=<dir> also saves the pictures.

const PHONE = { width: 390, height: 844 }
const COMPUTER = { width: 1360, height: 900 }

const shot = async (page: Page, name: string) => {
  if (process.env.SHOTS) await page.screenshot({ path: `${process.env.SHOTS}/kechagi-kun-${name}.png`, fullPage: true, animations: 'disabled' })
}
const sideways = (page: Page) => page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth)
const row = (page: Page, title: string) => page.getByRole('listitem').filter({ hasText: title })

test('the card opens the page, the page says why, and the full report is of that day and branch', async ({ page, api, signIn, reverb }) => {
  void reverb
  api.reports.story = story
  await page.setViewportSize(PHONE)
  await openSignedIn(page, signIn, '/dashboard')
  const card = page.getByRole('link', { name: /^Kechagi kun/ })
  await expect(card).toContainText("4 120 000 so'm")
  await expect(card).toContainText("970 000 so'm kam")
  expect(await unreadable(page)).toEqual([])
  await shot(page, 'bosh-sahifa-telefon')
  await card.click()

  await expect(page).toHaveURL(/\/reports\/yesterday$/)
  await expect(page.getByRole('heading', { level: 1, name: 'Kechagi kun' })).toBeVisible()
  await expect(page.getByText('30-dekabr, chorshanba')).toBeVisible()
  await expect(page.getByText("o'tgan chorshanbaga nisbatan")).toBeVisible()
  await expect(page.getByRole('heading', { name: 'Nega kamaydi' })).toBeVisible()
  await expect(row(page, "Lag'mon erta tugadi")).toContainText("14:10 dan keyin sotilmagan. O'tgan chorshanba shu soatdan keyin 22 ta sotilgan.")
  await expect(row(page, "Lag'mon erta tugadi")).toContainText('−585 200')
  await expect(row(page, "Onlayn buyurtma ko'paydi")).toContainText('+150 000')

  const full = page.getByRole('link', { name: "To'liq hisobotni ochish" })
  expect((await full.boundingBox())!.height).toBeGreaterThanOrEqual(44)
  await full.click()
  await expect(page).toHaveURL(/\/reports\?day=2026-12-30$/)
  await expect(page.getByRole('tab', { name: 'Kunlik' })).toHaveAttribute('aria-selected', 'true')
  await expect(page.getByTestId('day-report')).toBeVisible()
  expect(api.callsTo('GET', '/v1/owner/reports/day').map((call) => call.query)).toEqual([{ date: '2026-12-30' }])
})

test('another day by its address, and the branch of the top bar', async ({ page, api, signIn, reverb }) => {
  void reverb
  api.reports.story = { ...story, date: '2026-12-22', base_date: '2026-12-08', mode: 'revenue', direction: 'up', difference: '970000.00', reasons: [], other: '970000.00' }
  await openSignedIn(page, signIn, '/reports/yesterday?date=2026-12-22')
  await expect(page.getByRole('heading', { level: 1, name: '22-dekabr, seshanba' })).toBeVisible()
  await expect(page.getByText('Taomlar tushumi')).toBeVisible()
  await expect(page.getByText('8-dekabr, seshanbaga nisbatan')).toBeVisible()
  await expect(page.getByText('Bitta katta sabab topilmadi.')).toBeVisible()
  await shot(page, 'tushum-kompyuter')
  expect(api.callsTo('GET', '/v1/owner/reports/day-story').at(-1)?.query).toEqual({ date: '2026-12-22' })

  // The branch chosen in the top bar, as this browser remembers it
  await page.evaluate((key) => localStorage.setItem(key, '1'), `rz_branch:1:${OWNER.id}`)
  await page.reload()
  await expect(page.getByText('Taomlar tushumi')).toBeVisible()
  await expect(page.getByLabel('Filial', { exact: true })).toHaveValue('1')
  expect(api.callsTo('GET', '/v1/owner/reports/day-story').at(-1)?.query).toEqual({ date: '2026-12-22', branch_id: '1' })
})

test('a day that is not finished, and one without a sale', async ({ page, api, signIn, reverb }) => {
  void reverb
  await page.setViewportSize(PHONE)
  api.reports.story = { ...story, ...uncompared, state: 'open', value: null }
  await openSignedIn(page, signIn, '/reports/yesterday')
  await expect(page.getByText('Smena hali yopilmagan')).toBeVisible()
  await shot(page, 'tugamagan-telefon')
  api.reports.story = { ...story, ...uncompared, state: 'no_sales', value: '0.00' }
  await page.reload()
  await expect(page.getByText("Bu kuni sotuv bo'lmagan")).toBeVisible()
  await page.goto('/dashboard')
  await expect(page.getByRole('heading', { level: 1, name: 'Bosh sahifa' })).toBeVisible()
  await page.waitForLoadState('networkidle')
  await expect(page.getByRole('link', { name: /^Kechagi kun/ })).toHaveCount(0)
})

test('a profit of a part of the sales, compared over the dishes known on both days, on a holiday', async ({ page, api, signIn, reverb }) => {
  void reverb
  await page.setViewportSize(PHONE)
  api.reports.story = {
    ...story, holiday: true, coverage_percent: '72.4', compared_value: '3900000.00', refunded: '2500000.00', other: '-31400.00',
    reasons: [
      reason({ kind: 'sold_at_loss', amount: '-600000.00', name: 'Steyk', quantity: '80', base_quantity: '20', unit: 'piece', price: '10000.00' }),
      reason({ kind: 'taken_off', amount: '-300000.00', name: 'Manti', branch: 'Markaz', at: '15:00', base_quantity: '12', unit: 'piece' }),
      reason({ kind: 'average_bill', amount: '-188600.00', channel: 'hall', count: 82, price: '40000.00', base_price: '42300.00' }),
      REASONS.online,
    ],
  }
  await openSignedIn(page, signIn, '/reports/yesterday')
  await expect(page.getByText('Taxminiy foyda')).toBeVisible()
  await expect(page.getByText("Tannarxi kiritilgan taomlar bo'yicha: sotuvning 72,4 %")).toBeVisible()
  await expect(page.getByText('Bu kuni bayram edi.')).toBeVisible()
  await expect(page.getByText("Faqat retsepti o'zgarmagan taomlar solishtirildi.")).toBeVisible()
  await expect(page.getByText("Qaytarilgan pul ayirilmagan: 2 500 000 so'm")).toBeVisible()
  await expect(row(page, "Zarar keltiradigan Steyk ko'p sotildi")).toContainText("Har biri 10 000 so'm zarar keltiradi. 20 ta edi, 80 ta sotildi.")
  await expect(row(page, "Zalda o'rtacha chek kichraydi")).toContainText("42 300 dan 40 000 so'mga tushgan, 82 ta buyurtma bo'lgan.")
  expect(await sideways(page)).toBeLessThanOrEqual(0)
  expect(await unreadable(page)).toEqual([])
  await shot(page, 'taxminiy-telefon')
})

const TITLES = { uz: 'Kechagi kun', ru: 'Вчерашний день', en: 'Yesterday' }

for (const scheme of ['light', 'dark'] as const) {
  test(`readable on a phone and a computer, ${scheme}`, async ({ page, api, signIn, reverb }) => {
    void reverb
    api.reports.story = { ...story, other: '-12400.00' }
    await page.emulateMedia({ colorScheme: scheme })
    await openSignedIn(page, signIn, '/reports/yesterday')
    for (const [name, size] of [['telefon', PHONE], ['kompyuter', COMPUTER]] as const) {
      await page.setViewportSize(size)
      await expect(row(page, 'Boshqa sabablar')).toContainText('−12 400')
      expect(await sideways(page)).toBeLessThanOrEqual(0)
      expect(await unreadable(page)).toEqual([])
      await shot(page, `${name}-${scheme === 'light' ? 'kunduzgi' : 'tungi'}`)
    }
  })
}

for (const language of ['uz', 'ru', 'en'] as const) {
  test(`fits a narrow phone with the text twice as large, ${language}`, async ({ page, context, api, signIn, reverb }) => {
    void reverb
    api.reports.story = story
    await context.addCookies([{ name: 'rz_lang', value: language, domain: '127.0.0.1', path: '/' }])
    await page.setViewportSize({ width: 360, height: 800 })
    await openSignedIn(page, signIn, '/reports/yesterday')
    await expect(page.getByRole('heading', { level: 1, name: TITLES[language] })).toBeVisible()
    await expect(page.getByRole('listitem').filter({ hasText: "Lag'mon" })).toBeVisible()
    await shot(page, `telefon-${language}`)
    await page.evaluate(() => (document.documentElement.style.fontSize = '200%'))
    expect(await sideways(page)).toBeLessThanOrEqual(0)
    await shot(page, `katta-matn-${language}`)
  })
}
