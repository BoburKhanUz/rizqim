import type { Page } from '@playwright/test'
import { installDeletion } from '../deletionFlow'
import { settled } from '../settled'
import { answer, expect, test } from './sessionServer'

// The account's steps that cannot be undone, in the installed app: no way back while the server is asked, and no second tap
// that does what the first one did not mean
test.use({ locale: 'uz-UZ' })

const proved = () => ({ phone: '+998901234567', phone_verified_at: new Date().toISOString() })
const slow = (page: Page, path: string) =>
  page.route(`**${path}`, async (route) => {
    await new Promise((done) => setTimeout(done, 1200))
    await route.fallback()
  })

test('the deletion runs: back does nothing, and the app says goodbye', async ({ page, api, native, session }) => {
  session.hold({ ...api.user, ...proved() }, 24 * 60)
  installDeletion(api, '0.00')
  await slow(page, '/me/deletion')
  await page.goto('/profile/settings')
  await page.getByRole('link', { name: "Hisobni o'chirish" }).tap()
  await settled(page)
  await page.getByRole('button', { name: 'Davom etish' }).tap()
  await page.getByRole('textbox').fill('123456')
  await expect(page.getByRole('button', { name: 'Orqaga' })).toHaveCount(0)
  await native.back()
  await expect(page.getByRole('heading', { name: "So'rovingiz qabul qilindi" })).toBeVisible()
  await expect(page).toHaveURL(/\/profile\/delete$/)
})

test('the deletion gets no answer: after 20 seconds it says so, and back works', async ({ page, api, native, session }) => {
  test.setTimeout(60_000)
  session.hold({ ...api.user, ...proved() }, 24 * 60)
  installDeletion(api, '0.00')
  await page.goto('/profile/settings')
  await page.getByRole('link', { name: "Hisobni o'chirish" }).tap()
  await settled(page)
  await page.getByRole('button', { name: 'Davom etish' }).tap()
  await page.route('**/me/deletion', () => {})
  await page.getByRole('textbox').fill('123456')
  await expect(page.getByRole('button', { name: 'Orqaga' })).toHaveCount(0)
  await expect(page.getByRole('alert').filter({ hasText: "so'rov yetib borgani aniq emas" })).toBeVisible({ timeout: 25_000 })
  await native.back()
  await expect(page).toHaveURL(/\/profile\/settings$/)
})

test('the deletion was made, its answer lost: signed out, and the waiting comes after signing in', async ({ page, api, session }) => {
  session.hold({ ...api.user, ...proved() }, 24 * 60)
  const deletion = installDeletion(api, '0.00')
  await page.goto('/profile/delete')
  await page.getByRole('button', { name: 'Davom etish' }).tap()
  session.reply('/auth/refresh', { status: 401, body: { success: false, message: '', data: { reason: 'refresh_invalid' } } })
  await page.route('**/me/deletion', async (route) => {
    if (route.request().method() === 'OPTIONS') return route.fallback()
    api.handle('POST', '/me/deletion', {}, route.request().postDataJSON(), await route.request().headerValue('authorization'))
    await route.abort('connectionreset')
  })
  await page.getByRole('textbox').fill('123456')
  await expect(page.getByTestId('app-sign-in-gate')).toBeVisible()
  expect(deletion.state).not.toBeNull()
})

test('the number changes: back does nothing while the server is asked', async ({ page, api, native, session }) => {
  session.hold({ ...api.user, ...proved() }, 24 * 60)
  session.reply('/me/phone-change', answer('phone-change.200.old_phone'))
  session.reply('/me/phone-change/prove', answer('phone-change-prove.200.proved'))
  await slow(page, '/me/phone-change/prove')
  await page.goto('/profile/settings')
  await page.locator('a[href="/profile/phone"]').tap()
  await page.getByRole('textbox').fill('912345678')
  await settled(page)
  await page.getByRole('button', { name: 'Davom etish' }).tap()
  await expect(page.getByText(/eski raqamingizni tasdiqlang/)).toBeVisible()
  await page.getByRole('textbox').fill('123456')
  await expect(page.getByRole('button', { name: 'Orqaga' })).toHaveCount(0)
  await native.back()
  await expect(page.getByText(/eski raqamingizni tasdiqlang/)).toHaveCount(0)
  await expect(page).toHaveURL(/\/profile\/phone$/)
  // Nothing runs: back leaves it
  await native.back()
  await expect(page).toHaveURL(/\/profile\/settings$/)
})

test('"start again" tapped twice asks for no code', async ({ page, api, session }) => {
  session.hold({ ...api.user, ...proved() }, 24 * 60)
  session.reply('/me/phone-change', { status: 422, body: { success: false, message: 'x', data: { reason: 'phone_taken' } } })
  const sent = () => session.sent.filter(({ path }) => path === '/me/phone-change').length
  await page.goto('/profile/phone')
  await page.getByRole('textbox').fill('912345678')
  await settled(page)
  await page.getByRole('button', { name: 'Davom etish' }).tap()
  const again = page.getByRole('button', { name: 'Boshidan boshlash' })
  await settled(page)
  const box = (await again.boundingBox())!
  const at = [box.x + box.width / 2, box.y + box.height / 2] as const
  await page.touchscreen.tap(...at)
  await page.waitForTimeout(200)
  await page.touchscreen.tap(...at)
  await settled(page)
  await expect(page.getByRole('textbox')).toHaveValue('')
  expect(sent()).toBe(1)
})

test('signing out is not answered before the question can be read', async ({ page, api, session }) => {
  session.hold({ ...api.user, ...proved() }, 24 * 60)
  await page.goto('/profile/settings')
  await page.getByRole('button', { name: 'Hisobdan chiqish' }).tap()
  const yes = page.getByRole('alertdialog').getByRole('button', { name: 'Chiqish' })
  await yes.tap()
  await settled(page)
  await expect(page.getByTestId('app-sign-in-gate')).toHaveCount(0)
  await yes.tap()
  await expect(page.getByTestId('app-sign-in-gate')).toBeVisible()
})
