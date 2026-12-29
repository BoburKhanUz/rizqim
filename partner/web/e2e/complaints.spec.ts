import { expect, openSignedIn, test } from './fixtures'

// "Shikoyatlar": the number beside the section, the list, and the store's answer, which takes the number away.
test('the owner sees how many complaints wait, reads one and answers it', async ({ page, api, signIn, reverb }) => {
  void reverb
  api.complaints = [
    { id: 7, type: 'QUALITY_ISSUE', description: 'Osh sovuq keldi', status: 'pending', reply: null, resolution_comment: null, created_at: '2026-11-16T10:00:00+05:00', order: { uuid: 'o-7', short_code: 'AB12CD' }, user: { name: 'Olim' } },
  ]
  await openSignedIn(page, signIn, '/orders')
  const link = page.getByRole('link', { name: /^Shikoyatlar/ })
  await expect(link).toContainText('1 ta javobsiz shikoyat')
  await link.click()
  await expect(page.getByText('Osh sovuq keldi')).toBeVisible()
  await page.getByLabel('Mijozga javob').fill('Uzr, almashtiramiz')
  await page.getByRole('button', { name: 'Javob yuborish' }).click()
  await expect(page.getByText('Javob berilgan')).toBeVisible()
  await expect(link).not.toContainText('javobsiz')
  expect(api.callsTo('POST', '/v1/complaints/7/reply')[0].body).toEqual({ reply: 'Uzr, almashtiramiz' })
})
