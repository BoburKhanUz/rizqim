import { expect, test } from './fixtures'
import { settled } from './settled'

test('customer cancels a new unpaid order with a note and sees the reason', async ({ page, api }) => {
  const cancellable = api.addOrder({ status: 'new', payment_status: 'pending' })
  const accepted = api.addOrder({ status: 'accepted', payment_status: 'pending' })
  // An order is shown by its short code ("#E1")
  const code = (uuid: string) => `#${api.orders.find((order) => order.uuid === uuid)?.short_code}`

  await page.goto('/orders')
  const active = page.getByRole('region', { name: 'Faol buyurtmalar' })
  await expect(active.getByText(code(cancellable.uuid), { exact: true })).toBeVisible()
  await expect(active.getByText(code(accepted.uuid), { exact: true })).toBeVisible()

  await active.getByRole('link', { name: code(cancellable.uuid) }).click() // the order's own page
  await settled(page)
  await page.getByRole('button', { name: /Bekor qilish/ }).click()

  const dialog = page.getByRole('dialog')
  await dialog.getByLabel('Izoh (ixtiyoriy)').fill('Fikrimni o\'zgartirdim')
  await settled(page)
  await dialog.getByRole('button', { name: 'Bekor qilish', exact: true }).click()
  await expect(dialog).toBeHidden()

  const [request] = api.callsTo('POST', `/orders/${cancellable.uuid}/cancel`)
  expect(request.body).toEqual({ reason: 'customer_request', note: 'Fikrimni o\'zgartirdim' })

  // Said on the page; and the order left the active ones and is now in the history, with the reason and the note
  await expect(page.getByTestId('order-status')).toHaveText('Bekor qilindi')
  await page.goto('/orders')
  const history = page.getByRole('region', { name: 'Buyurtmalar tarixi' })
  await expect(history.getByText(code(cancellable.uuid), { exact: true })).toBeVisible()
  await expect(history.getByText('Bekor qilindi')).toBeVisible()
  await expect(history.getByText('Sizning so\'rovingizga ko\'ra')).toBeVisible()
  await expect(history.getByText('"Fikrimni o\'zgartirdim"')).toBeVisible()
  await expect(active.getByText(code(cancellable.uuid), { exact: true })).toHaveCount(0)
})

test('customer cannot cancel an order the store already accepted', async ({ page, api }) => {
  const accepted = api.addOrder({ status: 'accepted', payment_status: 'pending' })

  await page.goto('/orders')
  const active = page.getByRole('region', { name: 'Faol buyurtmalar' })
  await active.getByRole('link', { name: `#${accepted.short_code}` }).click()

  // The order's page is open (the complaint link is there), yet there is no way to cancel
  await expect(page.getByRole('link', { name: /Shikoyat qilish/ })).toBeVisible()
  await expect(page.getByRole('button', { name: /Bekor qilish/ })).toHaveCount(0)
})

test('customer cancels an order paid after the closing, which the store has not decided about', async ({ page, api }) => {
  const paid = api.addOrder({ status: 'new', payment_status: 'paid', payment_method: 'click', can_cancel: true })

  await page.goto('/orders')
  const active = page.getByRole('region', { name: 'Faol buyurtmalar' })
  await active.getByRole('link', { name: `#${paid.short_code}` }).click()
  await settled(page)
  await page.getByRole('button', { name: /Bekor qilish/ }).click()

  const dialog = page.getByRole('dialog')
  await expect(dialog).toContainText('To\'lovingiz qaytariladi')
  await settled(page)
  await dialog.getByRole('button', { name: 'Bekor qilish', exact: true }).click()
  await expect(dialog).toBeHidden()
  await page.goto('/orders')
  await expect(page.getByRole('region', { name: 'Buyurtmalar tarixi' }).getByText(`#${paid.short_code}`, { exact: true })).toBeVisible()
})
