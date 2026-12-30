import { expect, test } from './fixtures'

// P2-25: the stop-list and the batches ("qozon") on the phone

test.describe('stop-list', () => {
  test('a manager stops a dish with one tap, finds it by search and puts it back', async ({ page, api }) => {
    api.signInAs('manager')
    await page.goto('/admin/stoplist')

    await expect(page.getByRole('heading', { name: 'Stop-list va qozon', level: 1 })).toBeVisible()
    const lavash = page.getByRole('switch', { name: 'Sotuvda: Lavash' })
    await expect(lavash).toHaveAttribute('aria-checked', 'true')

    await lavash.click()
    await expect(lavash).toHaveAttribute('aria-checked', 'false')
    expect(api.callsTo('POST', '/owner/stop-list')[0].body).toEqual({ type: 'product', id: 1 })
    expect(api.staff.stopList).toHaveLength(1)

    // search, then the "stopped" view
    await page.getByRole('searchbox').fill('cola')
    await expect(page.getByRole('switch', { name: 'Sotuvda: Cola' })).toBeVisible()
    await expect(page.getByRole('switch', { name: 'Sotuvda: Lavash' })).toHaveCount(0)
    await page.getByRole('searchbox').fill('')
    await page.getByRole('button', { name: "To'xtatilgan (1)" }).click()
    await expect(page.getByRole('switch', { name: 'Sotuvda: Cola' })).toHaveCount(0)

    await page.getByRole('switch', { name: 'Sotuvda: Lavash' }).click()
    await expect(page.getByText("Hozir hech narsa to'xtatilmagan")).toBeVisible()
    expect(api.staff.stopList).toHaveLength(0)
  })

  test('an owner picks the branch first; the stop-list is that branch\'s', async ({ page, api }) => {
    api.signInAs('owner')
    await page.goto('/admin/stoplist')

    await page.getByRole('switch', { name: 'Sotuvda: Cola' }).click()
    await expect.poll(() => api.callsTo('POST', '/owner/stop-list').length).toBe(1)
    expect(api.callsTo('POST', '/owner/stop-list')[0].body).toEqual({ type: 'product', id: 2, branch_id: 1 })

    await page.getByRole('combobox', { name: 'Filial' }).selectOption({ label: 'Yunusobod filiali' })
    await expect(page.getByRole('switch', { name: 'Sotuvda: Cola' })).toHaveAttribute('aria-checked', 'true') // the other branch sells it
  })

  test('an extra (a sauce) can be stopped on its own', async ({ page, api }) => {
    api.signInAs('manager')
    await page.goto('/admin/stoplist')

    await page.getByRole('switch', { name: 'Sotuvda: Zaytun' }).click()

    await expect.poll(() => api.callsTo('POST', '/owner/stop-list').length).toBe(1)
    expect(api.callsTo('POST', '/owner/stop-list')[0].body).toEqual({ type: 'modifier', id: 3 })
  })
})

test.describe('batches', () => {
  test('a pot is counted again and ended with "Tugadi"; the next one starts with what it gave', async ({ page, api }) => {
    api.signInAs('manager')
    await page.goto('/admin/stoplist')
    await page.getByRole('button', { name: 'Qozon', exact: true }).click()
    await expect(page.getByText("Ochiq qozon yo'q")).toBeVisible()

    await page.getByRole('button', { name: 'Yangi qozon ochish' }).click()
    await page.getByLabel('Taom', { exact: true }).selectOption({ label: 'Osh' })
    await page.getByLabel(/nechta porsiya chiqadi/).fill('100')
    await page.getByLabel(/Izoh/).fill('Tushlik')
    await page.getByRole('button', { name: 'Qozonni ochish' }).click()

    const osh = page.getByRole('article', { name: 'Osh' })
    await expect(osh.getByText('100 / 100 dona')).toBeVisible()
    expect(api.callsTo('POST', '/owner/batches')[0].body).toEqual({ product_id: 5, quantity: 100, label: 'Tushlik' })

    // 10 on the count
    await osh.getByRole('button', { name: /^Sanash/ }).click()
    const dialog = page.getByRole('dialog')
    await dialog.getByLabel('Hozirgi qoldiq').fill('10')
    await dialog.getByRole('button', { name: 'Saqlash' }).click()
    await expect(osh.getByText('10 / 100 dona')).toBeVisible()

    // ... and the pot is empty
    await osh.getByRole('button', { name: /^Tugadi/ }).click()
    const question = page.getByRole('alertdialog')
    await expect(question).toContainText("Qozon bo'shadimi?")
    await expect(question).toContainText('Bu Osh sotuvdan olinadi.')
    await question.getByRole('button', { name: 'Tugadi', exact: true }).click()
    await expect(page.getByText("Ochiq qozon yo'q")).toBeVisible()
    expect(api.callsTo('POST', `/owner/batches/${api.staff.batches[0].id}/close`)[0].body).toEqual({ empty: true })
    expect(api.staff.batches[0]).toMatchObject({ is_open: false, quantity_left: 0 })

    // the ready number: a tap selects it, typing replaces it
    await page.getByRole('button', { name: 'Yangi qozon ochish' }).click()
    await page.getByLabel('Taom', { exact: true }).selectOption({ label: 'Osh' })
    const quantity = page.getByLabel(/nechta porsiya chiqadi/)
    await expect(quantity).toHaveValue('90')
    await expect(page.getByText('Oldingi qozondan 90 porsiya chiqqan')).toBeVisible()
    await quantity.click()
    await page.keyboard.type('95')
    await expect(quantity).toHaveValue('95')
  })

  test('waits for an amount; a second pot of the dish stands with the first under one sum', async ({ page, api }) => {
    api.signInAs('manager')
    await page.goto('/admin/stoplist')
    await page.getByRole('button', { name: 'Qozon', exact: true }).click()
    const start = async (amount: string) => {
      await page.getByRole('button', { name: 'Yangi qozon ochish' }).click()
      await page.getByLabel('Taom', { exact: true }).selectOption({ label: 'Osh' })
      await page.getByLabel(/nechta porsiya chiqadi/).fill(amount)
    }
    await start('0')
    await expect(page.getByRole('button', { name: 'Qozonni ochish' })).toBeDisabled() // zero is not an amount

    await page.getByLabel(/nechta porsiya chiqadi/).fill('20')
    await page.getByRole('button', { name: 'Qozonni ochish' }).click()
    await expect(page.getByText('20 / 20 dona')).toBeVisible()

    await start('10')
    await page.getByRole('button', { name: 'Qozonni ochish' }).click()
    const osh = page.getByRole('article', { name: 'Osh' })
    await expect(osh.getByText('30 / 30 dona')).toBeVisible()
    await expect(osh.getByRole('listitem')).toHaveCount(2)
    await expect(osh.getByText('10 / 10 dona')).toBeVisible()
  })
})
