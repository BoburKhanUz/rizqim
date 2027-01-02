import { mkdirSync } from 'node:fs'
import type { Page } from '@playwright/test'
import { addDish, begin, button, CODE, expect, fixture, internet, PHOTO, press, test, uuidOf, work } from './fixtures'

// AGENTS_SHOTS=<dir>: every screen as a picture, to lay beside the approved ones
const DIR = process.env.AGENTS_SHOTS
test.skip(!DIR, 'AGENTS_SHOTS is not set')

const shoot = async (page: Page, name: string) => {
  mkdirSync(DIR!, { recursive: true })
  await page.waitForTimeout(350)
  await page.screenshot({ path: `${DIR}/${name}.png`, animations: 'disabled' })
}

const LOOKS = [
  { mark: '', width: 390, scheme: 'light' },
  { mark: '-dark', width: 390, scheme: 'dark' },
  { mark: '-320', width: 320, scheme: 'light' },
] as const

for (const { mark, width, scheme } of LOOKS) {
  const all = mark === ''
  test.describe(`at ${width}px, ${scheme}`, () => {
    test.use({ viewport: { width, height: width === 320 ? 640 : 844 }, colorScheme: scheme })

    test('the lists and the help', async ({ page, api }) => {
      // The phone has said before where it is
      await page.addInitScript(() => localStorage.setItem('rizqim-agents:7:position', 'true'))
      await page.goto('/agents/')
      await expect(page.getByText('Borish kerak')).toBeVisible()
      await expect(page.getByText(/ m$| km$/).first()).toBeHidden().catch(() => {})
      await shoot(page, `Main${mark}`)
      if (!all) return
      await page.goto('/agents/joylar')
      await expect(page.getByText('Ishlayapti').first()).toBeVisible()
      await shoot(page, 'Joylarim')
      for (const [name, place] of [['Joy', 7], ['Joy-ariza', 2], ['Joy-qaytarildi', 5], ['Joy-tekshiruvda', 4]] as const) {
        await page.goto(`/agents/joylar/${uuidOf(place)}`)
        await expect(page.getByText('Tarix')).toBeVisible()
        await shoot(page, name)
      }
      for (const [name, path] of [['Yordam', ''], ['Gap', '/gap'], ['Hisob', '/hisob']]) {
        await page.goto(`/agents/yordam${path}`)
        await expect(page.getByRole('heading').first()).toBeVisible()
        if (name === 'Hisob') {
          for (let i = 0; i < 7; i++) await button(page, "Kuniga nechta buyurtma: ko'paytirish").click()
          for (let i = 0; i < 11; i++) await button(page, "Bitta buyurtma o'rtacha: ko'paytirish").click()
        }
        await shoot(page, name)
      }
      api.today = fixture('agents.today.done').response.data
      await page.goto('/agents/')
      await expect(page.getByText('Bugungi ishlar tugadi')).toBeVisible()
      await shoot(page, 'Bugun-tugadi')
      await internet(page, api, false)
      await expect(page.getByText("Internet yo'q.")).toBeVisible()
      await shoot(page, 'Bugun-tugadi-offline')
    })

    test('the pay', async ({ page, api }) => {
      const shot = async (name: string, path: string, words: string | RegExp) => {
        await page.goto(`/agents${path}`)
        await expect(page.getByText(words).first()).toBeVisible()
        await shoot(page, `${name}${mark}`)
      }
      const long = async (name: string) => {
        const { width: wide, height } = page.viewportSize()!
        const whole = await page.evaluate(() => document.documentElement.scrollHeight)
        await page.setViewportSize({ width: wide, height: whole })
        await shoot(page, `${name}${mark}`)
        await page.setViewportSize({ width: wide, height })
      }
      await shot('Haqim', '/haqim', 'Shu oy kamida')
      await long('Haqim-butun')
      await shot('Haqim-joylar', '/haqim/joylar', 'Qanday hisoblanadi?')
      await shot('Joy-haq', `/joylar/${uuidOf(7)}`, 'Ochilgan joy haqi')
      await page.goto('/agents/haqim/xato')
      await page.getByLabel(/Qaysi joy/).selectOption({ label: 'Namuna somsaxonasi' })
      await button(page, 'Buyurtma kam yozilgan').click()
      await page.getByLabel('Izoh, shart emas').fill("12-fevralda 6 ta buyurtma bo'lgan, 4 tasi ko'rinyapti")
      await shoot(page, `Etiroz${mark}`)
      if (!all) return
      await press(page, 'Yuborish')
      await expect(page.getByText('Ofisga yuborildi')).toBeVisible()
      await shoot(page, 'Etiroz-yuborildi')
      await page.goto('/agents/haqim/xato')
      await press(page, 'Yuborish')
      await shoot(page, 'Etiroz-kamchilik')
      await page.getByLabel(/Qaysi joy/).selectOption({ label: 'Namuna kafesi' })
      await button(page, 'Buyurtma kam yozilgan').click()
      await shoot(page, 'Etiroz-yozilgan')
      await shot('Haqim-otgan-oy', '/haqim?oy=2027-01', 'Yanvar kamida')
      for (const state of ['counting', 'earned', 'missed', 'no_contract']) {
        api.places.get(uuidOf(7)).pay = fixture(`agents.place.open.${state}`).response.data.pay
        await shot(`Joy-haq-${state}`, `/joylar/${uuidOf(7)}`, 'Ochilgan joy haqi')
      }
      for (const state of ['debt', 'empty', 'ended', 'late', 'negative', 'no_contract', 'share_unset', 'tax_unset', 'unset', 'yatt']) {
        api.pay = fixture(`agents.pay.${state}`).response.data
        await shot(`Haqim-${state}`, '/haqim', /\d+–?\d* fevral|Shartnoma|belgilanmagan/)
      }
      await shot('Haqim-joylar-unset', '/haqim/joylar', /Buyurtmalardan haq/)
      api.pay = fixture('agents.pay').response.data
      await shot('Haqim', '/haqim', 'Shu oy kamida')
      await internet(page, api, false)
      await expect(page.getByText("Internet yo'q.")).toBeVisible()
      await shoot(page, 'Haqim-offline')
    })

    test('a new place', async ({ page }) => {
      await page.goto('/agents/yangi')
      await page.getByLabel('Joyning nomi').fill('Choyxona Na')
      await expect(page.getByText('Ulangan')).toBeVisible()
      await shoot(page, `Yangi-qidiruv${mark}`)
      const uuid = await begin(page)
      await button(page, 'Choyxona').click()
      await expect(page.getByText("Navoiy ko'chasi, 24")).toBeVisible()
      await expect(page.locator('.leaflet-tile-loaded').first()).toBeVisible()
      await shoot(page, `Yangi-joy${mark}`)
      await page.getByLabel("Tashqi ko'rinishi rasmi").setInputFiles(PHOTO)
      await expect(page.getByText('Rasm yuborildi')).toBeVisible()
      if (all) {
        await page.evaluate(() => window.scrollTo(0, 9999))
        await shoot(page, 'Yangi-joy-pasti')
        await button(page, "O'zgartirish").first().click()
        await shoot(page, 'Yangi-joy-xarita')
        await button(page, 'Tayyor').click()
      }
      await press(page, 'Davom etish')
      if (all) await shoot(page, 'Yangi-rozilik-telefon')
      await page.getByLabel('Restoran egasining telefoni').fill('900000000')
      await press(page, 'Kod yuborish')
      await page.getByLabel('6 xonali kod').fill(CODE.slice(0, 4))
      await shoot(page, `Yangi-rozilik${mark}`)
      await page.getByLabel('6 xonali kod').fill('111111')
      await press(page, 'Tasdiqlash')
      if (all) {
        await expect(page.getByText("Kod noto'g'ri")).toBeVisible()
        await shoot(page, 'Yangi-rozilik-xato')
      }
      await page.getByLabel('6 xonali kod').fill(CODE)
      await press(page, 'Tasdiqlash')
      if (!all) return
      await shoot(page, 'Yangi-menyu-bosh')
      await button(page, 'Taom yozish').click()
      await page.getByRole('dialog').getByLabel('Nomi').fill('Osh')
      await shoot(page, 'Yangi-menyu-varaq')
      for (const [name, price] of [["Osh (to'y oshi)", '45000'], ["Lag'mon", '38000'], ['Manti, 5 dona', '35000'], ["Somsa (go'shtli)", '9000'], ["Mol go'shtidan shashlik", '18000'], ['Achichuk', '15000'], ["Ko'k choy", '5000'], ['Shurva', '30000'], ['Non', '4000'], ['Norin', '']]) await addDish(page, name, price)
      await button(page, 'Yopish').click()
      await shoot(page, 'Yangi-menyu')
      await press(page, 'Davom etish')
      await shoot(page, 'Yangi-tartib')
      await button(page, /Buyurtma kimga keladi/).click()
      await button(page, 'Xodim').click()
      await page.getByLabel('Xodimning ismi').fill('Alisher, kassir')
      await page.getByLabel('Xodimning telefoni').fill('901112233')
      await shoot(page, 'Yangi-tartib-xodim')
      await button(page, 'Tayyor').click()
      await press(page, 'Tekshirishga yuborish')
      await shoot(page, 'Yangi-tartib-kamchilik')
      await page.goto(`/agents/joylar/${uuid}/3`)
      await button(page, 'Narx yozish').click()
      await page.getByLabel("Narxi, so'm").fill('40000')
      await page.getByRole('dialog').getByRole('button', { name: 'Saqlash' }).click()
      await press(page, 'Davom etish')
      await work(page)
      await button(page, 'Olib ketish').click()
      await shoot(page, 'Yangi-tartib-tolgan')
      await press(page, 'Tekshirishga yuborish')
      await expect(page.getByText('Choyxona Namuna yuborildi')).toBeVisible()
      await shoot(page, 'Yangi-yuborildi')
      await page.goto(`/agents/joylar/${uuidOf(5)}/1`)
      await expect(page.getByText('RIZQIM qaytardi')).toBeVisible()
      await shoot(page, 'Qaytarildi')
    })

    test('the opening', async ({ page, api }) => {
      const uuid = uuidOf(6)
      await page.goto(`/agents/joylar/${uuid}/ochish`)
      await expect(page.getByText('Joyni ochamiz')).toBeVisible()
      await shoot(page, `Ishga-tushirish${mark}`)
      if (!all) return
      await button(page, 'Sinov buyurtma yuborish').click()
      await expect(page.getByText('kutyapmiz')).toBeVisible()
      await shoot(page, 'Ishga-tushirish-kutish')
      api.places.get(uuid).checks.test_order = { state: 'not_accepted', expires_at: null, passed_at: null }
      await expect(page.getByText('Qabul qilinmadi')).toBeVisible()
      await shoot(page, 'Ishga-tushirish-qabul-qilinmadi')
      api.acceptTest(uuid)
      Object.assign(api.places.get(uuid).checks, { can_open: true, staff_trained: { done: true, at: null }, stand: { done: true, at: null } })
      await page.reload()
      await expect(button(page, 'Joyni ochish')).toBeVisible()
      await shoot(page, 'Ishga-tushirish-tayyor')
      await press(page, 'Joyni ochish')
      await expect(page.getByText('Joy ochildi').first()).toBeVisible()
      await shoot(page, 'Joy-ochildi')
    })

    test('signing in', async ({ page, api }) => {
      test.skip(!all)
      for (const [name, answer] of [['Kirish-taklifsiz', 'agents.session.403.not_invited'], ['Kirish-rozilik', 'agents.session.needs_consent'], ['Kirish-yopiq', 'agents.404.not_found']]) {
        api.session = fixture(answer)
        await page.goto('/agents/')
        await expect(page.getByRole('button')).toBeVisible()
        await shoot(page, name)
      }
      await page.evaluate(() => sessionStorage.setItem('__telegram__initParams', '{}'))
      await page.reload()
      await expect(button(page, 'Telegram orqali kirish')).toBeVisible()
      await shoot(page, 'Kirish')
    })
  })
}
