import type { Page } from '@playwright/test'
import { installDeletion } from './deletionFlow'
import { expect, test } from './fixtures'
import { aboveKeyboard, PHONE, type } from './keyboardFlow'
import { settled } from './settled'

// The orders' and the profile's screens with a field, while something is typed, in both builds (the installed app's own
// keyboard events: e2e/app/keyboard-account.spec.ts). KEYBOARD_SHOTS=<dir> also saves pictures.

test.use({ viewport: PHONE })

// Inside Telegram the arrow is Telegram's own and not on the page
const isApp = () => test.info().project.name === 'app'
const wayBack = (page: Page) => (isApp() ? page.getByRole('button', { name: 'Orqaga' }) : page.getByRole('heading', { level: 1 }))

/** Pressed while the keyboard is open, the button does its work at the first tap: it does not move away from under it. */
const pressed = async (press: Promise<void>, sent: () => unknown[]) => {
  await press
  await expect.poll(() => sent().length).toBe(1)
}

test('the rating: the stars, the words and the button', async ({ page, api }) => {
  const order = api.addOrder({ status: 'delivered', payment_status: 'paid' })
  await page.goto(`/orders/${order.uuid}/rate`)
  const field = page.getByRole('textbox')
  await type(page, field)
  await aboveKeyboard(page, 'Baholash', { field, button: page.getByRole('button', { name: 'Yuborish' }), out: isApp() ? page.getByRole('button', { name: 'Yopish' }).first() : page.getByRole('radio').first() })
})

test('cancelling an order: the note, and both answers', async ({ page, api }) => {
  const order = api.addOrder({ status: 'new', payment_status: 'pending' })
  await page.goto(`/orders/${order.uuid}`)
  await page.getByRole('button', { name: 'Bekor qilish' }).click()
  const dialog = page.getByRole('dialog')
  await type(page, dialog.getByRole('textbox'))
  await aboveKeyboard(page, 'Bekor', { field: dialog.getByRole('textbox'), button: dialog.getByRole('button', { name: 'Bekor qilish' }), out: dialog.getByRole('button', { name: 'Yopish' }) })
  await settled(page)
  await pressed(dialog.getByRole('button', { name: 'Bekor qilish' }).click(), () => api.callsTo('POST', `/orders/${order.uuid}/cancel`))
})

test('a complaint', async ({ page, api }) => {
  const order = api.addOrder({ status: 'delivered', payment_status: 'paid' })
  await page.goto(`/complaints?orderId=${order.id}`)
  const field = page.getByRole('textbox')
  await type(page, field)
  await aboveKeyboard(page, 'Shikoyat', { field, button: page.getByRole('button', { name: 'Yuborish' }), out: wayBack(page) })
  await field.fill('Taom sovuq keldi')
  const handle = api.handle.bind(api)
  const sent: unknown[] = []
  api.handle = (...args) => {
    if (args[0] !== 'POST' || args[1] !== '/complaints') return handle(...args)
    sent.push(args[3])
    return { status: 201, body: { success: true, message: '' } }
  }
  await pressed(page.getByRole('button', { name: 'Yuborish' }).click(), () => sent)
})

test('the name', async ({ page, api }) => {
  const handle = api.handle.bind(api)
  api.handle = (...args) => (args[1] === '/user/profile' ? { status: 200, body: { success: true, message: '' } } : handle(...args))
  await page.goto('/profile/info')
  const field = page.getByRole('textbox', { name: 'Ism-familiya' })
  await expect(field).toHaveValue(api.user.name)
  await type(page, field)
  await aboveKeyboard(page, 'Malumotlar', { field, button: page.getByRole('button', { name: 'Saqlash' }), out: wayBack(page) })
  // Saved at the first tap: the page is left
  await settled(page)
  await page.getByRole('button', { name: 'Saqlash' }).click()
  await expect(page).toHaveURL(/\/profile$/)
})

test('an address: its name, the street and the note for the courier', async ({ page, api }) => {
  await page.goto('/profile/addresses/new')
  await expect.poll(() => api.callsTo('GET', '/locations').length).toBe(1)
  const button = page.getByRole('button', { name: 'Manzilni saqlash' })
  for (const [name, shot] of [[/Manzil nomi/, 'Manzil-nomi'], [/^Manzil$/, 'Manzil'], [/Kuryerga eslatma/, 'Manzil-eslatma']] as const) {
    const field = page.getByRole('textbox', { name })
    await type(page, field)
    await aboveKeyboard(page, shot, { field, button, out: wayBack(page) })
    await page.setViewportSize(PHONE)
  }
})

test('deleting the account: the code', async ({ page, api }) => {
  installDeletion(api, '15000.00')
  await page.goto('/profile/delete')
  await page.getByRole('checkbox').check()
  await page.getByRole('button', { name: 'Davom etish' }).click()
  const field = page.getByRole('textbox')
  await type(page, field)
  await aboveKeyboard(page, 'Ochirish', { field, button: page.getByRole('button', { name: 'Davom etish' }), out: wayBack(page) })
})

test('the Mini App: another number in the profile, then its code', async ({ page, api }) => {
  test.skip(isApp(), 'the installed app has a page of its own for it')
  const handle = api.handle.bind(api)
  api.handle = (...args) => {
    if (args[1] === '/phone/send-code') return { status: 200, body: { success: true, message: '', code: null } }
    const reply = handle(...args)
    const data = (reply.body as { data?: Record<string, unknown> }).data
    if (['/auth/telegram', '/user'].includes(args[1]) && data) data.sms_verification_required = true
    return reply
  }
  await page.goto('/profile/info')
  await page.getByRole('button', { name: "O'zgartirish" }).click()
  const number = page.getByRole('textbox', { name: 'Telefon raqam' })
  await number.fill('+998912345678')
  await type(page, number)
  await aboveKeyboard(page, 'Malumotlar-raqam', { field: number, button: page.getByRole('button', { name: 'Saqlash' }), out: wayBack(page) })
  await settled(page)
  await page.getByRole('button', { name: 'Saqlash' }).click()
  const dialog = page.getByRole('dialog')
  await dialog.getByRole('button', { name: 'Tasdiqlash' }).click()
  await aboveKeyboard(page, 'Malumotlar-kod', { field: dialog.getByRole('textbox'), button: dialog.getByRole('button', { name: 'Kodni tasdiqlash' }), out: dialog.getByRole('button', { name: 'Yopish' }) })
})
