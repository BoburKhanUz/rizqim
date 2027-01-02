import { button, expect, internet, press, test } from './fixtures'

test.use({ viewport: { width: 360, height: 740 } })
test.slow()

test('from the card on Bugun to a word to the office, kept while there is no internet', async ({ page, api }) => {
  await page.goto('/agents/')
  await page.getByRole('link', { name: /Fevral oyidagi haqingiz/ }).click()
  await expect(page.getByRole('heading', { name: 'Haqim' })).toBeVisible()
  await page.getByRole('link', { name: /^Buyurtmalardan/ }).click()
  await expect(page.getByText('1–20 fevral, 6 ta joydan')).toBeVisible()
  await page.getByRole('link', { name: 'Xato bormi? Yozing' }).click()

  await page.getByLabel(/Qaysi joy/).selectOption({ label: 'Namuna somsaxonasi' })
  await button(page, 'Buyurtma kam yozilgan').click()
  await page.getByLabel('Izoh, shart emas').fill("12-fevralda 6 ta buyurtma bo'lgan")
  await internet(page, api, false)
  await press(page, 'Yuborish')
  await expect(page.getByText(/Internet kelganda qayta/)).toBeVisible()
  await internet(page, api, true)
  await page.reload()
  await expect(page.getByLabel('Izoh, shart emas')).toHaveValue("12-fevralda 6 ta buyurtma bo'lgan")
  await press(page, 'Yuborish')
  await expect(page.getByText('Ofisga yuborildi')).toBeVisible()
  const [sent] = api.sent('POST', /\/pay\/disputes$/)
  expect(sent.body).toMatchObject({ month: '2027-02', place_uuid: '0198c0de-0000-4000-8000-000000000034', kind: 'orders' })

  await page.waitForTimeout(750) // as press()
  await page.getByRole('link', { name: 'Haqimga qaytish' }).click()
  await expect(page.getByRole('heading', { name: 'Haqim' })).toBeVisible()
  await expect(page.getByText('Kutilmoqda')).toHaveCount(2)
})

test('the month chosen stays over the screens under it', async ({ page }) => {
  await page.goto('/agents/haqim')
  await page.getByLabel('Oy', { exact: true }).selectOption('2027-01')
  await expect(page.getByText('1–31 yanvar', { exact: true })).toBeVisible()
  await page.getByRole('link', { name: /^Buyurtmalardan/ }).click()
  await expect(page.getByText('1–31 yanvar, 2 ta joydan')).toBeVisible()
  await button(page, 'Orqaga').click()
  await expect(page.getByLabel('Oy', { exact: true })).toHaveValue('2027-01')
})
