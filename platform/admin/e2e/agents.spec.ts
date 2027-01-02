import type { Page } from '@playwright/test'
import { expect, openSignedIn, test, VALID_CODE } from './fixtures'

// Agentlar: an agent is invited by a one-time link, what they send is checked and approved or given back, a blocked one's places go
// to another, and an application from the site is given to one. The owner often does it on a phone.

async function confirmStepUp(page: Page) {
  const stepUp = page.getByRole('alertdialog', { name: 'Amalni tasdiqlang' })
  await stepUp.getByLabel('6 xonali kod').fill(VALID_CODE)
  await stepUp.getByRole('button', { name: 'Tasdiqlash' }).click()
}

async function noHorizontalScroll(page: Page) {
  const { scroll, client } = await page.evaluate(() => ({ scroll: document.documentElement.scrollWidth, client: document.documentElement.clientWidth }))
  expect(scroll, 'the page scrolls sideways').toBeLessThanOrEqual(client)
}

test('an agent is invited, blocked, and their places go to another', async ({ page, api, signIn }) => {
  api.agents.enabled = true
  await openSignedIn(page, signIn, '/today')
  await page.getByRole('link', { name: 'Agentlar' }).click()
  await expect(page.getByRole('heading', { name: 'Agentlar', level: 1 })).toBeVisible()

  await page.getByRole('button', { name: 'Agent taklif qilish' }).click()
  const invite = page.getByRole('dialog', { name: 'Agent taklif qilish' })
  await invite.getByLabel('Ism familiya').fill('Nodira Namunayeva')
  await invite.getByLabel('Telefon').fill('+998935550044')
  await invite.getByLabel('Viloyat').selectOption('Toshkent shahri')
  await invite.getByLabel('Tuman').selectOption('Yunusobod tumani')
  await invite.getByRole('button', { name: 'Taklif yuborish' }).click()
  await confirmStepUp(page)
  const link = page.getByRole('dialog', { name: 'Taklif havolasi' })
  await expect(link.getByLabel('Taklif havolasi')).toHaveValue(/^https:\/\/t\.me\/NamunaAgentBot\?startapp=i_/)
  await link.getByRole('button', { name: 'Tayyor' }).click()
  await expect(page.getByRole('button', { name: /^Nodira Namunayeva/ })).toContainText('Taklif yuborilgan')

  // Jasur is blocked already: what is not open yet goes to Sardor
  await page.getByRole('button', { name: /^Jasur/ }).click()
  await page.getByRole('button', { name: "Joylarini ko'chirish" }).click()
  await page.getByLabel('Qaysi agentga').selectOption({ label: 'Sardor Namunayev, Chilonzor tumani' })
  await page.getByRole('button', { name: "O'tkazish" }).click()
  await expect(page.getByText("Joylar boshqa agentga o'tkazildi.")).toBeVisible()

  await page.getByRole('button', { name: /^Sardor/ }).click()
  await page.getByRole('button', { name: 'Bloklash' }).click()
  await page.getByLabel('Sabab').fill('Ishdan ketdi')
  await page.getByRole('button', { name: 'Bloklash' }).click()
  await expect(page.getByText('Agent bloklandi.')).toBeVisible()
  expect(api.agents.agents.find((agent) => agent.name.startsWith('Sardor'))).toMatchObject({ state: 'blocked', block_reason: 'Ishdan ketdi' })
})

test('a place is approved after the call, another is given back with a reason', async ({ page, api, signIn }) => {
  api.agents.enabled = true
  await openSignedIn(page, signIn, '/agents')
  await page.getByRole('tab', { name: 'Yangi joylar (2)' }).click()
  await page.getByRole('button', { name: /^Namuna kafesi/ }).click()
  await expect(page.getByRole('list', { name: 'Tekshiruv' })).toContainText('Restoran egasi rozi')
  await expect(page.getByRole('img', { name: "Tashqi ko'rinish rasmi" })).toBeVisible()
  await expect(page.locator('.leaflet-container')).toBeVisible()
  await page.getByLabel('STIR').fill('123456789')
  await page.getByLabel('Yuridik nomi').fill('"NAMUNA TAOM" MCHJ')
  await page.getByRole('button', { name: "Qo'ng'iroq qildim, tasdiqlash" }).click()
  await confirmStepUp(page)
  await expect(page.getByText('Joy tasdiqlandi. Agent endi uni ochishi mumkin.')).toBeVisible()
  expect(api.agents.approved).toEqual([{ uuid: api.agents.places[0]!.uuid, tin: '123456789', legal_name: '"NAMUNA TAOM" MCHJ' }])
  await expect(page.getByRole('button', { name: /^Namuna kafesi/ })).toBeHidden()

  await page.getByRole('button', { name: /^Namuna oshxonasi 2/ }).click()
  await expect(page.getByRole('list', { name: 'Tekshiruv' })).toContainText("O'xshash joy bor")
  await page.getByRole('button', { name: 'Agentga qaytarish' }).click()
  const back = page.getByRole('dialog', { name: 'Agentga qaytarish: Namuna oshxonasi 2' })
  await back.getByLabel('Sabab').fill('Bu joy allaqachon ulangan')
  await back.getByRole('button', { name: 'Agentga qaytarish' }).click()
  await expect(page.getByText("Tekshiriladigan joy yo'q")).toBeVisible()
  expect(api.agents.places[1]).toMatchObject({ step: 'returned', return_reason: 'Bu joy allaqachon ulangan' })
})

test.describe("To'lov", () => {
  const PAY = "1–15 fevral uchun to'lov"

  test('who pays makes the list, a superadmin approves it and each contract is marked as paid', async ({ page, api, signIn }) => {
    api.agents.enabled = true
    api.addMember({ name: 'Moliya Namunayeva', email: 'moliya@rizqim.uz', platform_role: 'finance', twoFactor: true })
    await openSignedIn(page, signIn, '/agents', 'moliya@rizqim.uz')
    await expect(page.getByRole('heading', { name: PAY })).toBeVisible()
    await expect(page.getByRole('tab')).toHaveText(["To'lov"])
    await page.getByRole('button', { name: /^Jasur/ }).click()
    await page.getByRole('button', { name: 'Tuzatish: Jasur Namunayev' }).click()
    await page.getByLabel('Nima qilinadi').selectOption('Haqidan ayiriladi')
    await page.getByLabel("Summa, so'm").fill('4444')
    await page.getByLabel('Sabab').fill('Tekshirilmoqda')
    await page.getByRole('button', { name: 'Tuzatishni yozish' }).click()
    await confirmStepUp(page)
    await expect(page.getByText('Tuzatish yozildi.')).toBeVisible()
    expect(api.agents.pay.corrections).toMatchObject([{ amount: '-4444', dispute_uuid: null }])
    await page.getByRole('button', { name: "Ro'yxat tuzish" }).click()
    await expect(page).toHaveURL(/\/agents\?tab=pay&list=88$/)
    await expect(page.getByText(/tasdiqlaydi/).first()).toBeVisible()
    await expect(page.getByRole('button', { name: 'Tasdiqlash' })).toHaveCount(0)
    await expect(page.getByRole('button', { name: 'Rad etish' })).toBeVisible()
    // The browser's "back" is the tab again, where the same period has its list already
    await page.goBack()
    await page.getByRole('button', { name: "Ro'yxat tuzish" }).click()
    await page.getByRole('button', { name: "Shu ro'yxatni ochish" }).click()
    await expect(page.getByText(/^Tuzdi: /)).toBeVisible()

    await openSignedIn(page, signIn, '/agents?tab=pay&list=88')
    await page.getByRole('button', { name: 'Tasdiqlash' }).click()
    await confirmStepUp(page)
    await expect(page.getByText("Ro'yxat tasdiqlandi.")).toBeVisible()
    await page.getByRole('button', { name: /^Dilshod.*NAMUNA-10\/2/ }).click()
    await expect(page.getByRole('list', { name: 'Ochilgan joylar' })).toContainText('44 ta mijoz sanalgan')
    await page.getByRole('button', { name: "To'landi: Dilshod Namunayev" }).click()
    await page.getByLabel("O'tkazma raqami").fill('NAMUNA-701')
    await page.getByRole('dialog').getByRole('button', { name: "To'landi" }).click()
    await expect(page.getByText(/^Kartaga, № NAMUNA-701/)).toBeVisible()
    await Promise.all([page.waitForEvent('download'), page.getByRole('button', { name: /Excel/ }).click()])
    expect(api.metrics.exports).toEqual([{ list: 'agent_pay', query: { list_id: '88' } }])
    await page.getByRole('button', { name: "To'lovga qaytish" }).click()
    await expect(page.getByRole('list', { name: "Ro'yxatlar" })).toContainText("1 / 4 to'landi")
    expect(api.agents.pay.lists[0]!.payouts.filter((row) => row.paid).map((row) => row.id)).toEqual([903])
  })

  test('without internet a press says so, and nothing is done by itself when it is back', async ({ page, context, api, signIn }) => {
    api.agents.enabled = true
    await openSignedIn(page, signIn, '/agents?tab=pay')
    const make = page.getByRole('button', { name: "Ro'yxat tuzish" })
    await expect(make).toBeVisible()
    await context.setOffline(true)
    await make.click()
    await expect(page.getByText("Serverga ulanib bo'lmadi. Internetni tekshiring.")).toBeVisible()
    await expect(make).toBeEnabled()
    await context.setOffline(false)
    await page.waitForTimeout(1500)
    expect(api.agents.pay.lists).toHaveLength(0)
    await make.click()
    await confirmStepUp(page)
    await expect(page).toHaveURL(/list=88$/)
  })

  test('sales types a contract and answers a dispute, and sees no list of the pay', async ({ page, api, signIn }) => {
    api.agents.enabled = true
    api.addMember({ name: 'Ofis Namunayeva', email: 'ofis@rizqim.uz', platform_role: 'sales', twoFactor: true })
    await openSignedIn(page, signIn, '/agents', 'ofis@rizqim.uz')
    await page.getByRole('button', { name: /^Sardor/ }).click()
    await page.getByRole('button', { name: 'Shartnoma' }).click()
    await page.getByRole('button', { name: 'Yangi shartnoma' }).click()
    await page.getByLabel('Turi').selectOption('YaTT shartnomasi')
    await page.getByLabel('Raqami').fill('NAMUNA-7/3')
    await page.getByLabel('Boshlanadi').fill('2027-05-01')
    await page.getByRole('button', { name: 'Saqlash' }).click()
    await confirmStepUp(page)
    await expect(page.getByText('Shartnoma saqlandi.')).toBeVisible()
    expect(api.agents.pay.contracts[0]).toMatchObject({ kind: 'yatt', number: 'NAMUNA-7/3', starts_on: '2027-05-01', ends_on: null })

    await page.getByRole('tab', { name: "E'tirozlar (2)" }).click()
    await page.getByRole('button', { name: /^Dilshod.*Kechikdi/ }).click()
    await expect(page.getByRole('button', { name: 'Tuzatish' })).toHaveCount(0)
    await page.getByLabel('Javob').fill('Tekshirdik, haqi keyingi davrda yoziladi.')
    await page.getByRole('button', { name: 'Javob berish' }).click()
    await expect(page.getByText('Javob yuborildi.')).toBeVisible()
    await expect(page.getByRole('tab', { name: "E'tirozlar (1)" })).toBeVisible()
    await expect(page.getByRole('heading', { name: PAY })).toHaveCount(0)
  })
})

test('while agents are off nothing of them is there', async ({ page, signIn }) => {
  await openSignedIn(page, signIn, '/agents')
  await expect(page).toHaveURL(/\/today$/)
  await expect(page.getByRole('navigation', { name: 'Asosiy menyu' }).getByRole('link', { name: 'Agentlar' })).toHaveCount(0)
  await page.goto('/stores/applications/7a7a7a7a-0000-4000-8000-000000000007')
  await expect(page.getByText("Mas'ul yo'q")).toBeVisible()
  await expect(page.getByText('Agent', { exact: true })).toHaveCount(0)
})

test.describe('on a phone', () => {
  test.use({ viewport: { width: 390, height: 844 } })

  test('a place opens over the list and "back" returns to it; an application is given to an agent', async ({ page, api, signIn }) => {
    api.agents.enabled = true
    await openSignedIn(page, signIn, '/agents')
    await expect(page.getByRole('button', { name: /^Sardor/ })).toBeVisible()
    await noHorizontalScroll(page)
    await page.getByRole('tab', { name: 'Yangi joylar (2)' }).click()
    const row = page.getByRole('button', { name: /^Namuna oshxonasi 2/ })
    await row.click()
    await expect(page.getByRole('list', { name: 'Tekshiruv' })).toBeVisible()
    await expect(row).toBeHidden()
    await noHorizontalScroll(page)
    await page.goBack()
    await expect(row).toBeVisible()

    await page.goto('/stores/applications/7a7a7a7a-0000-4000-8000-000000000007')
    await page.getByRole('button', { name: 'Agentga berish' }).click()
    const give = page.getByRole('dialog', { name: 'Agentga berish' })
    await give.getByLabel('Agent').selectOption({ label: 'Sardor Namunayev, Chilonzor tumani' })
    await give.getByRole('button', { name: 'Agentga berish' }).click()
    await expect(page.getByRole('link', { name: 'Sardor Namunayev' })).toBeVisible()
    await noHorizontalScroll(page)
  })

  test("To'lov, a list and an agent's month fit a phone; a dispute is corrected before it is answered", async ({ page, api, signIn }) => {
    const shot = async (name: string) => {
      if (process.env.SHOTS) await page.screenshot({ path: `${process.env.SHOTS}/admin-pay-${name}.png`, fullPage: !(await page.getByRole('dialog').count()), animations: 'disabled' })
    }
    api.agents.enabled = true
    api.agents.pay.add()
    await openSignedIn(page, signIn, '/agents?tab=pay')
    await expect(page.getByRole('list', { name: "Agentlar bo'yicha" })).toBeVisible()
    await expect(page.getByRole('list', { name: "E'tirozlar" })).toBeVisible()
    await noHorizontalScroll(page)
    await shot('tab')

    await page.getByRole('button', { name: /^Sardor.*Buyurtma kam yozilgan/ }).click()
    await shot('dispute')
    await page.getByRole('button', { name: 'Tuzatish', exact: true }).click()
    await page.getByLabel("Summa, so'm").fill('2500')
    await page.getByLabel('Sabab').fill('Uchta buyurtma hisobga olinmagan edi')
    await shot('correction')
    await page.getByRole('button', { name: 'Tuzatishni yozish' }).click()
    await confirmStepUp(page)
    await expect(page.getByRole('dialog')).toContainText("+2 500 so'm")
    await page.getByLabel('Javob').fill('Tuzatish yozdik.')
    await page.getByRole('button', { name: 'Javob berish' }).click()
    await expect(page.getByText('Javob yuborildi.')).toBeVisible()
    expect(api.agents.pay.corrections).toMatchObject([{ amount: '2500', dispute_uuid: '0198c0de-0000-4000-8000-000000000061' }])

    await page.goto('/agents?tab=pay&list=88')
    await page.getByRole('button', { name: /^Dilshod.*NAMUNA-10\/2/ }).click()
    await noHorizontalScroll(page)
    await shot('list')

    await page.goto('/agents')
    await expect(page.getByRole('button', { name: /^Sardor/ })).toBeVisible()
    await noHorizontalScroll(page)
    await shot('agents')
    await page.getByRole('button', { name: /^Sardor/ }).click()
    await shot('agent')
    await page.getByRole('button', { name: 'Haqi', exact: true }).click()
    await expect(page.getByText('1–20 fevral: jami')).toBeVisible()
    await noHorizontalScroll(page)
    await shot('month')
  })
})
