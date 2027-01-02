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
})
