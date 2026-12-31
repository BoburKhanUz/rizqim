import type { Page } from '@playwright/test'
import { unreadable } from './catalogFlow'
import { expect, test } from './fixtures'

// The Mini App asks a customer without a number for one (components/PhoneVerificationModal.tsx). Low phone, and Telegram
// making the page smaller for the keyboard: the field, the button and the other ways on are all above it.
//
// APP_SHOTS_DIR=<dir> also saves screenshots there.

test.use({ locale: 'uz-UZ', viewport: { width: 360, height: 640 } })

const keyboard = (page: Page, open: boolean) => page.setViewportSize({ width: 360, height: open ? 340 : 640 })
const shoot = (page: Page, name: string) => (process.env.APP_SHOTS_DIR ? page.screenshot({ path: `${process.env.APP_SHOTS_DIR}/${name}.png` }) : null)

const TEXTS = [
  { locale: 'uz-UZ', phone: 'Telefon raqam', send: 'Tasdiqlash', code: 'SMS kod', confirm: 'Kodni tasdiqlash', change: "Raqamni o'zgartirish", again: 'Kodni qayta yuborish', shot: '' },
  { locale: 'ru-RU', phone: 'Номер телефона', send: 'Подтвердить', code: 'SMS-код', confirm: 'Подтвердить код', change: 'Изменить номер', again: 'Отправить код еще раз', shot: '-ru' },
]

for (const t of TEXTS) test(`the number, then the code: everything stays above the keyboard, ${t.locale}`, async ({ page, api, context }) => {
  // The language the person picked, as the app keeps it
  await context.addInitScript(([key, language]) => localStorage.setItem(key, JSON.stringify({ state: { language }, version: 0 })), ['restaurant-language-store', t.locale.slice(0, 2)])
  await page.clock.install()
  api.user = { ...api.user, phone: null }
  api.phoneCode = '482193'
  await page.goto('/')
  const prompt = page.getByRole('alertdialog')
  const button = (name: string) => prompt.getByRole('button', { name, exact: true })
  const phone = prompt.getByLabel(t.phone)
  await expect(phone).toBeVisible()
  expect(await unreadable(page)).toEqual([])
  await shoot(page, `phone-prompt${t.shot}`)

  await phone.click()
  await keyboard(page, true)
  await phone.pressSequentially('901234567')
  await expect(phone).toBeInViewport({ ratio: 1 })
  await expect(button(t.send)).toBeInViewport({ ratio: 1 })
  await shoot(page, `phone-prompt${t.shot}-keyboard`)
  await button(t.send).click()

  const code = prompt.getByLabel(t.code)
  await expect(code).toBeFocused()
  await code.pressSequentially('482193')
  await expect(code).toBeInViewport({ ratio: 1 })
  await expect(button(t.confirm)).toBeInViewport({ ratio: 1 })
  await shoot(page, `phone-prompt-code${t.shot}-keyboard`)
  // Without scrolling, and the same once the code may be asked for again
  await expect(button(t.change)).toBeInViewport({ ratio: 1 })
  // The countdown sets its next second only once the last one is drawn
  for (let second = 0; second < 62; second += 1) await page.clock.runFor(1000)
  await expect(button(t.again)).toBeInViewport({ ratio: 1 })
  await expect(button(t.change)).toBeInViewport({ ratio: 1 })
  expect(await prompt.evaluate((element) => [element.scrollWidth - element.clientWidth, element.scrollHeight - element.clientHeight])).toEqual([0, 0])
  await shoot(page, `phone-prompt-again${t.shot}-keyboard`)
  await keyboard(page, false)
  expect(await unreadable(page)).toEqual([])
  await shoot(page, `phone-prompt-code${t.shot}`)
  await button(t.confirm).click()
  await expect(prompt).toHaveCount(0)
  expect(api.calls.filter((call) => call.path.startsWith('/phone/')).map((call) => call.body)).toEqual([{ phone: '+998901234567' }, { phone: '+998901234567', code: '482193' }])
})
