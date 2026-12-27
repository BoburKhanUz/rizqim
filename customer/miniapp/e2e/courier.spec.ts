import type { Page } from '@playwright/test'
import { unreadable } from './catalogFlow'
import { expect, test } from './fixtures'

async function reads(page: Page, name: string): Promise<void> {
  for (const colorScheme of ['dark', 'light'] as const) {
    await page.emulateMedia({ colorScheme })
    expect.soft(await unreadable(page), `${name}, ${colorScheme}`).toEqual([])
  }
}

test('courier picks up an assigned order and hands it over', async ({ page, api }) => {
  const courier = api.signInAs('courier')
  const order = api.addOrder({ status: 'courier_assigned', order_type: 'delivery', type: 'delivery', courier_id: courier.id, short_code: 'D300', address: 'Chilonzor 9, 14-uy' })

  await page.goto('/courier')
  await expect(page.getByRole('heading', { name: courier.name })).toBeVisible()
  await expect(page.getByRole('button', { name: /^Faol \(1\)$/ })).toBeVisible()
  await expect(page.getByText('#D300')).toBeVisible()
  await expect(page.getByText('Mijoz Test')).toBeVisible()
  await expect(page.getByText('Lavash x1')).toBeVisible()
  await expect(page.getByText('Chilonzor 9, 14-uy')).toBeVisible()
  await reads(page, 'an assigned order')

  // courier_assigned -> on_the_way
  await page.getByRole('button', { name: /Yo'lga chiqdim/ }).click()
  // click() does not wait for the request it causes
  await expect.poll(() => api.callsTo('POST', `/orders/${order.uuid}/status`).length).toBe(1)
  expect(api.callsTo('POST', `/orders/${order.uuid}/status`)[0].body).toEqual({ status: 'on_the_way' })
  await expect(page.getByRole('button', { name: /Yetkazib berdim/ })).toBeVisible()
  await expect(page.getByRole('button', { name: /Yo'lga chiqdim/ })).toHaveCount(0)
  await reads(page, 'an order on the way')

  // on_the_way -> delivered: the delivery leaves the active list and is counted among today's
  await page.getByRole('button', { name: /Yetkazib berdim/ }).click()
  await expect.poll(() => api.callsTo('POST', `/orders/${order.uuid}/complete`).length).toBe(1)
  await expect(page.getByText('Sizga hali buyurtma biriktirilmagan')).toBeVisible()
  await expect(page.getByRole('button', { name: /^Faol \(0\)$/ })).toBeVisible()
  await expect(page.getByRole('button', { name: /^Topshirilganlar \(1\)$/ })).toBeVisible()
  await reads(page, 'nothing to deliver')
  await page.getByRole('button', { name: /^Topshirilganlar \(1\)$/ }).click()
  await expect(page.getByText('#D300')).toBeVisible()
  await reads(page, 'the delivered ones')
})
