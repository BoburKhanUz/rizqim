import { look } from './checkoutFlow'
import { installDeletion } from './deletionFlow'
import { TELEGRAM_ID } from './fakeApi'
import { expect, relaunchAs, test } from './fixtures'
import { settled } from './settled'

// C1-W5: deleting the account from the Mini App (the installed app: e2e/app/account-deletion.spec.ts)
test('what is lost is said first, the cashback is given up in so many words, then the waiting screen and the way back', async ({ page, api }) => {
  const deletion = installDeletion(api, '15000.00')
  await page.goto('/profile/settings')
  await expect(page.getByRole('button', { name: /^Telefon orqali kirishni yoqish/ })).toBeVisible()
  const ask = page.getByRole('link', { name: "Hisobni o'chirish" })
  await ask.scrollIntoViewIfNeeded()
  await look(page, 'tg-profile-account')
  await ask.click()
  await expect(page.getByText(/^Keshbekingiz: 15\s000/)).toBeVisible()
  await expect(page.getByRole('heading', { name: 'Nima qoladi' })).toBeVisible()
  await look(page, 'tg-deletion-explain')
  const next = page.getByRole('button', { name: 'Davom etish' })
  await expect(next).toBeDisabled()
  await page.getByRole('checkbox').check()
  await settled(page)
  await next.click()
  await page.getByRole('textbox').fill('111111')
  await expect(page.getByText(/Kod noto'g'ri/)).toBeVisible()
  await look(page, 'tg-deletion-code')
  expect(deletion.state).toBeNull()
  await page.getByRole('textbox').fill('123456')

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

test('asked for in a Mini App opened long ago: it has to be opened again to take it back, and says so', async ({ page, api }) => {
  const deletion = installDeletion(api, '0.00')
  await page.goto('/profile/settings')
  const ask = page.getByRole('link', { name: "Hisobni o'chirish" })
  await expect(ask).toBeVisible()
  // The server takes no launch older than 10 minutes, and every session ends with the request
  api.now = () => Date.now() + 11 * 60_000
  await ask.click()
  await settled(page)
  await page.getByRole('button', { name: 'Davom etish' }).click()
  await page.getByRole('textbox').fill('123456')
  await expect(page.getByRole('heading', { name: "Hisobingiz o'chiriladi" })).toBeVisible()

  await page.getByRole('button', { name: "O'chirishni bekor qilish" }).click()
  await expect(page.getByText("Telegram'dan qayta oching")).toBeVisible()
  await expect(page.getByRole('heading', { name: "Hisobingiz o'chiriladi" })).toBeVisible()
  await expect(page.getByRole('button', { name: 'Ilovani yopish' })).toBeVisible()
  await look(page, 'tg-deletion-reopen')
  expect(deletion.state).not.toBeNull()

  api.now = () => Date.now()
  await relaunchAs(page, TELEGRAM_ID)
  await page.goto('/')
  await page.getByRole('button', { name: "O'chirishni bekor qilish" }).click()
  await expect(page.getByRole('heading', { name: 'Lavash' })).toBeVisible()
  expect(deletion.state).toBeNull()
})

test('the answer is lost on the way: the request was made, and the waiting screen comes by itself', async ({ page, api }) => {
  const deletion = installDeletion(api, '0.00')
  await page.goto('/profile/delete')
  await page.getByRole('button', { name: 'Davom etish' }).click()
  await page.route('**/me/deletion', async (route) => {
    api.handle('POST', '/me/deletion', {}, route.request().postDataJSON(), await route.request().headerValue('authorization'))
    await route.abort('connectionreset')
  })
  await page.getByRole('textbox').fill('123456')
  await expect(page.getByRole('heading', { name: "Hisobingiz o'chiriladi" })).toBeVisible()
  expect(deletion.state).not.toBeNull()
})

test('held back: the reason is said', async ({ page, api }) => {
  installDeletion(api, '0.00').state = { state: 'held', held_reason: 'refund_due' }
  await page.goto('/')
  await expect(page.getByRole('heading', { name: "Hisobingiz o'chiriladi" })).toBeVisible()
  await look(page, 'tg-deletion-held')
  await expect(page.getByRole('button', { name: "O'chirishni bekor qilish" })).toBeVisible()
})

// K2: a former courier's account with a store
test('held back by a courier’s debt: the day the account goes anyway is said', async ({ page, api }) => {
  installDeletion(api, '0.00').state = { state: 'held', held_reason: 'courier_debt', execute_after: '2027-01-29T10:00:00Z' }
  await page.goto('/')
  await expect(page.getByText("kuryer bo'lib ishlagan restoraningizga pul berishingiz kerak", { exact: false })).toContainText('29')
  await look(page, 'tg-deletion-courier-debt')
})

test('switched off on the server: the settings do not mention it', async ({ page, api }) => {
  installDeletion(api, '0.00').open = false
  const asked = page.waitForResponse('**/api/v1/user')
  await page.goto('/profile/settings')
  await asked
  await expect(page.getByRole('heading', { name: 'Sozlamalar', level: 1 })).toBeVisible()
  await expect(page.getByRole('link', { name: "Hisobni o'chirish" })).toHaveCount(0)
})
