import type { Locator } from '@playwright/test'
import { installDeletion } from '../deletionFlow'
import { aboveKeyboard, PHONE } from '../keyboardFlow'
import { settled } from '../settled'
import { answer, expect, test } from './sessionServer'

// The installed app's own screens with a field, while the phone says how tall its keyboard is and leaves the page as it
// was (iOS): nothing may be left under it. The phone that makes the page smaller: e2e/keyboard-orders.spec.ts
test.use({ viewport: PHONE, locale: 'uz-UZ' })

const proved = () => ({ phone: '+998901234567', phone_verified_at: new Date().toISOString() })

test('another number: the number, then the code from the old one and from the new one', async ({ page, api, native, session }) => {
  session.hold({ ...api.user, ...proved() }, 24 * 60)
  session.reply('/me/phone-change', answer('phone-change.200.old_phone'))
  session.reply('/me/phone-change/prove', answer('phone-change-prove.200.proved'))
  await page.goto('/profile/phone')
  const field = page.getByRole('textbox')
  const button = page.getByRole('button', { name: 'Davom etish' })
  const out = page.getByRole('button', { name: 'Orqaga' })
  await field.fill('912345678')
  await native.keyboard(300)
  await aboveKeyboard(page, 'Raqam', { field, button, out })
  await settled(page)
  await button.click()
  await expect(page.getByText(/eski raqamingizni tasdiqlang/)).toBeVisible()
  await aboveKeyboard(page, 'Raqam-kod', { field, button, out })
  await field.fill('123456')
  await expect(page.getByText(/eski raqamingizni tasdiqlang/)).toHaveCount(0)
  await aboveKeyboard(page, 'Raqam-yangi-kod', { field, button, out })
})

test('the keyboard over the page: the profile, the complaint, the rating, the deletion code', async ({ page, api, native, session }) => {
  session.hold({ ...api.user, ...proved() }, 24 * 60)
  installDeletion(api, '15000.00')
  const order = api.addOrder({ status: 'delivered', payment_status: 'paid' })
  const back = page.getByRole('button', { name: 'Orqaga' })
  const check = async (name: string, field: Locator, button: string, out = back) => {
    await field.click()
    await native.keyboard(300)
    await aboveKeyboard(page, `${name}-ustida`, { field, button: page.getByRole('button', { name: button }), out })
  }
  await page.goto('/profile/info')
  await check('Malumotlar', page.getByRole('textbox', { name: 'Ism-familiya' }), 'Saqlash')
  await page.goto('/profile/addresses/new')
  await check('Manzil', page.getByRole('textbox', { name: /Kuryerga eslatma/ }), 'Manzilni saqlash')
  await page.goto(`/complaints?orderId=${order.id}`)
  await check('Shikoyat', page.getByRole('textbox'), 'Yuborish')
  await page.goto(`/orders/${order.uuid}/rate`)
  await check('Baholash', page.getByRole('textbox'), 'Yuborish', page.getByRole('button', { name: 'Yopish' }).first())
  await page.goto('/profile/delete')
  await page.getByRole('checkbox').check()
  await page.getByRole('button', { name: 'Davom etish' }).click()
  await check('Ochirish', page.getByRole('textbox'), 'Davom etish')
})
