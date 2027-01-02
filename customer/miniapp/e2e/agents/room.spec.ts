import type { Page } from '@playwright/test'
import { aboveKeyboard, PHONE, type } from '../keyboardFlow'
import { doubleText, lost } from '../textRoom'
import { begin, button, expect, press, test, uuidOf } from './fixtures'

const SCREENS: [string, string][] = [
  ['Borish kerak', '/'], ["O'xshash|Yangi joy", '/yangi'], ['Joylarim', '/joylar'], ['Tarix', `/joylar/${uuidOf(7)}`], ['Tarix', `/joylar/${uuidOf(2)}`],
  ['Joy haqida', `/joylar/${uuidOf(5)}/1`], ['roziligi', `/joylar/${uuidOf(5)}/2`], ['roziligi', `/joylar/${uuidOf(1)}/2`], ['taom', `/joylar/${uuidOf(5)}/3`], ['Ish tartibi', `/joylar/${uuidOf(5)}/4`],
  ['yuborildi', `/joylar/${uuidOf(4)}/yuborildi`], ['Joyni ochamiz', `/joylar/${uuidOf(6)}/ochish`],
  ["Shu oy kamida", '/haqim'], ['Yanvar kamida', '/haqim?oy=2027-01'], ['Qanday hisoblanadi', '/haqim/joylar'], ["Nima noto'g'ri", '/haqim/xato'],
  ["Ko'p so'raladi", '/yordam'], ["E'tirozga javob", '/yordam/gap'], ['Sizga bir oyda', '/yordam/hisob'],
]

const settle = (page: Page) => page.evaluate(() => new Promise((done) => requestAnimationFrame(() => requestAnimationFrame(() => requestAnimationFrame(done)))))

for (const scheme of ['light', 'dark'] as const) {
  test.describe(scheme, () => {
    test.use({ viewport: { width: 320, height: 640 }, colorScheme: scheme })

    test('every word has room on the narrowest phone, and with the text twice as large on a common one', async ({ page }) => {
      test.setTimeout(90_000)
      for (const [words, path] of SCREENS) {
        await page.setViewportSize({ width: 320, height: 640 })
        await page.goto(`/agents${path}`)
        await expect(page.getByText(new RegExp(words)).first()).toBeVisible()
        const light = await page.evaluate(() => {
          const [r, g, b] = (/\d+, \d+, \d+/.exec(getComputedStyle(document.body).backgroundColor)?.[0] ?? '').split(',').map(Number)
          return r + g + b > 384
        })
        expect.soft(light, `${path}: the colours of the ${scheme} theme`).toBe(scheme === 'light')
        await settle(page)
        expect.soft(await lost(page), path).toEqual([])
        await page.setViewportSize({ width: 360, height: 740 })
        await doubleText(page)
        await settle(page)
        expect.soft(await lost(page), `${path}, large text`).toEqual([])
      }
    })
  })
}

test.describe('with the keyboard open', () => {
  test.use({ viewport: PHONE })

  test('a word to the office about the pay and its button are above it', async ({ page }) => {
    await page.goto('/agents/haqim/xato')
    await button(page, 'Boshqa').click()
    const note = page.getByLabel('Izoh')
    await type(page, note)
    await aboveKeyboard(page, 'agents-wrong', { field: note, button: page.getByTestId('bottom-dock').getByRole('button', { name: 'Yuborish' }), out: button(page, 'Orqaga') })
  })

  test('what is typed in and the main button are above it', async ({ page }) => {
    const dock = (name: string | RegExp) => page.getByTestId('bottom-dock').getByRole('button', { name })
    const out = button(page, 'Orqaga')
    const closed = () => page.setViewportSize(PHONE)

    await page.goto('/agents/yangi')
    await type(page, page.getByLabel('Joyning nomi'))
    await aboveKeyboard(page, 'agents-search', { field: page.getByLabel('Joyning nomi'), button: dock(/davom etish/i), out })
    await closed()

    await begin(page)
    const owner = page.getByLabel('Restoran egasining ismi')
    await button(page, 'Choyxona').click()
    await type(page, owner)
    await aboveKeyboard(page, 'agents-about', { field: owner, button: dock('Davom etish'), out })
    await closed()

    await press(page, 'Davom etish')
    await press(page, /davom etish/)
    const phone = page.getByLabel('Restoran egasining telefoni')
    await type(page, phone)
    await aboveKeyboard(page, 'agents-phone', { field: phone, button: dock('Kod yuborish'), out })
    await phone.fill('901234567')
    await press(page, 'Kod yuborish')
    const code = page.getByLabel('6 xonali kod')
    await expect(code).toBeFocused()
    await aboveKeyboard(page, 'agents-code', { field: code, button: dock('Tasdiqlash'), out })
    await closed()

    await button(page, /Rozilikni keyin/).click()
    await button(page, 'Taom yozish').click()
    const sheet = page.getByRole('dialog')
    for (const name of ['Nomi', "Narxi, so'm"]) {
      await type(page, sheet.getByLabel(name))
      await aboveKeyboard(page, `agents-dish-${name.slice(0, 4)}`, { field: sheet.getByLabel(name), button: sheet.getByRole('button', { name: 'Saqlash va yana' }), out: sheet.getByRole('button', { name: 'Yopish' }) })
      await closed()
    }
  })
})
