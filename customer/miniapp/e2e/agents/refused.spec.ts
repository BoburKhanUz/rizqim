import { addDish, button, expect, press, test, uuidOf } from './fixtures'

test.use({ viewport: { width: 360, height: 740 } })
test.slow()

test('what the server refuses is not left out of the sending, and outlives the app being closed', async ({ page, api }) => {
  // Agreed and whole but for the menu; the server will not take one of the prices
  const uuid = uuidOf(5)
  const place = api.places.get(uuid)
  const before = structuredClone(place.menu)
  api.wrong = (body) => (body.menu ?? []).flatMap(({ price }: { price: string | null }, at: number) => (Number(price) > 1_000_000 ? [`menu.${at}.price`] : []))
  const words = page.getByText(`"Chuchvara" taomining narxi qabul qilinmadi. Tekshirib, to'g'rilang.`)

  await page.goto(`/agents/joylar/${uuid}/3`)
  await button(page, 'Taom yozish').click()
  await addDish(page, 'Chuchvara', '38000000')
  await addDish(page, 'Norin', '40000')
  await button(page, 'Yopish').click()
  await expect(words).toBeVisible()

  await press(page, 'Davom etish')
  await press(page, 'Tekshirishga yuborish')
  // Back at the menu, with the reason; the office has nothing of it
  await expect(page).toHaveURL(new RegExp(`${uuid}/3$`))
  await expect(words).toBeVisible()
  expect(api.sent('POST', /\/submit$/)).toHaveLength(0)
  expect(place.menu).toEqual(before)

  await page.waitForTimeout(400)
  await page.reload()
  await expect(words).toBeVisible()
  await expect(page.getByText(`Menyuda ${before.length + 2} ta taom`)).toBeVisible()

  await button(page, /^Chuchvara/).click()
  await page.getByLabel("Narxi, so'm").fill('38000')
  await page.waitForTimeout(750) // as press()
  await page.getByRole('dialog').getByRole('button', { name: 'Saqlash' }).click()
  await expect(words).toBeHidden()
  await press(page, 'Davom etish')
  await press(page, 'Tekshirishga yuborish')
  await expect(page.getByText(/ yuborildi$/)).toBeVisible()
  expect(place.step).toBe('in_review')
  expect(place.menu.slice(before.length).map(({ name, price }: { name: string; price: string }) => [name, price])).toEqual([['Chuchvara', '38000'], ['Norin', '40000']])
})
