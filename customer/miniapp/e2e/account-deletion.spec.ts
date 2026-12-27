import { look } from './checkoutFlow'
import { installDeletion } from './deletionFlow'
import { expect, test } from './fixtures'

// C1-W5: deleting the account from the Mini App (the installed app: e2e/app/account-deletion.spec.ts)
test('what is lost is said first, the cashback is given up in so many words, then the waiting screen and the way back', async ({ page, api }) => {
  const deletion = installDeletion(api, '15000.00')
  await page.goto('/profile')
  await expect(page.getByRole('button', { name: /^Telefon orqali kirishni yoqish/ })).toBeVisible()
  await page.getByRole('button', { name: "Hisobni o'chirish" }).scrollIntoViewIfNeeded()
  await look(page, 'tg-profile-account')
  await page.getByRole('button', { name: "Hisobni o'chirish" }).click()
  const dialog = page.getByRole('dialog')
  await expect(dialog).toContainText(/Keshbekingiz: 15\s000/)
  await expect(dialog).toContainText('Nima qoladi')
  await look(page, 'tg-deletion-explain')
  const next = dialog.getByRole('button', { name: 'Davom etish' })
  await expect(next).toBeDisabled()
  await dialog.getByRole('checkbox').check()
  await next.click()
  await dialog.getByRole('textbox').fill('111111')
  await expect(dialog).toContainText("Kod noto'g'ri")
  await look(page, 'tg-deletion-code')
  expect(deletion.state).toBeNull()
  await dialog.getByRole('textbox').fill('123456')

  await expect(page.getByRole('heading', { name: "Hisobingiz o'chiriladi" })).toBeVisible()
  await expect(page.getByText(/10/).first()).toBeVisible()
  await look(page, 'tg-deletion-waiting')
  // In place of the whole app, also after opening it again
  await page.goto('/')
  await expect(page.getByRole('heading', { name: "Hisobingiz o'chiriladi" })).toBeVisible()
  await expect(page.getByRole('link', { name: 'Savat' })).toHaveCount(0)

  await page.getByRole('button', { name: "O'chirishni bekor qilish" }).click()
  await expect(page.getByRole('heading', { name: 'Lavash' })).toBeVisible()
  expect(deletion.state).toBeNull()
})

test('held back: the reason is said', async ({ page, api }) => {
  installDeletion(api, '0.00').state = { state: 'held', held_reason: 'refund_due' }
  await page.goto('/')
  await expect(page.getByRole('heading', { name: "Hisobingiz o'chiriladi" })).toBeVisible()
  await look(page, 'tg-deletion-held')
  await expect(page.getByRole('button', { name: "O'chirishni bekor qilish" })).toBeVisible()
})

test('switched off on the server: the profile does not mention it', async ({ page, api }) => {
  installDeletion(api, '0.00').open = false
  const asked = page.waitForResponse('**/api/v1/user')
  await page.goto('/profile')
  await asked
  await expect(page.getByRole('heading', { name: 'Profil', level: 1 })).toBeVisible()
  await expect(page.getByRole('button', { name: "Hisobni o'chirish" })).toHaveCount(0)
})
