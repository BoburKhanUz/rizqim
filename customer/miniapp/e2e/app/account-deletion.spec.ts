import { look } from '../checkoutFlow'
import { EXECUTE_AFTER, installDeletion } from '../deletionFlow'
import { settled } from '../settled'
import { expect, test } from './sessionServer'

// C1-W5: deleting the account from the installed app (the Mini App: e2e/account-deletion.spec.ts)
test.use({ locale: 'uz-UZ' })
const proved = () => ({ phone: '+998901234567', phone_verified_at: new Date().toISOString() })

test('asked for, signed out with the day it happens; signed in again it can be taken back', async ({ page, api, session }) => {
  session.hold({ ...api.user, ...proved() }, 24 * 60)
  const deletion = installDeletion(api, '15000.00')
  await page.goto('/profile/settings')
  await page.getByRole('link', { name: "Hisobni o'chirish" }).click()
  await expect(page.getByText(/^Keshbekingiz: 15\s000/)).toBeVisible()
  await page.getByRole('checkbox').check()
  await settled(page)
  await page.getByRole('button', { name: 'Davom etish' }).click()
  await page.getByRole('textbox').fill('123456')
  await expect(page.getByRole('heading', { name: "So'rovingiz qabul qilindi" })).toBeVisible()
  await look(page, 'app-deletion-done')
  expect(deletion.state).toMatchObject({ state: 'pending' })
  await settled(page)
  await page.getByRole('button', { name: 'Tushunarli' }).click()
  await expect(page.getByTestId('app-sign-in-gate')).toBeVisible()
  await expect.poll(() => session.holds().session).toBe(false)

  session.deletion = { state: 'pending', execute_after: EXECUTE_AFTER }
  session.hold({ ...api.user, ...proved() }, 24 * 60)
  await page.goto('/')
  await expect(page.getByRole('heading', { name: "Hisobingiz o'chiriladi" })).toBeVisible()
  await page.getByRole('button', { name: "O'chirishni bekor qilish" }).click()
  await expect(page.getByRole('heading', { name: 'Lavash' })).toBeVisible()
})

test('switched off on the server: the settings do not mention it', async ({ page, api, session }) => {
  session.hold({ ...api.user, ...proved() }, 24 * 60)
  installDeletion(api, '0.00').open = false
  await page.goto('/profile/settings')
  await expect(page.getByRole('button', { name: 'Hisobdan chiqish' })).toBeVisible()
  await expect(page.getByRole('link', { name: "Hisobni o'chirish" })).toHaveCount(0)
})
