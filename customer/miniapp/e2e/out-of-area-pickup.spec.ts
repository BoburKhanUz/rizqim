import { expect, test, userStorageKey } from './fixtures'
import { mainButton, pause } from './cartFlow'

// Round X2: the whole way of a customer nobody delivers to. The lists narrowed to the address are empty, the
// out-of-area screen names the nearest store to collect an order from, and the cart (whose GET /stores?for=checkout does
// not hold that store) takes the store's branches from its menu: pickup only, at the nearest branch.

// Zangiota: 19 km from the Chilonzor branch (radius 15 km) and 12 km from the Sergeli one (radius 5 km)
const ADDRESS = { id: 1, title: 'Uy', address: "Zangiota tumani, Eshonguzar", lat: 41.19, lng: 69.01, is_default: true }
const SERGELI = { id: 2, store_id: 1, name: 'Sergeli filiali', latitude: 41.2, longitude: 69.15, radius_km: 5, address: 'Sergeli, 7-mavze', phone: null }

test('an address nobody delivers to: the nearest store, then a pickup order placed at its nearest branch', async ({ page, api }) => {
  api.listByDeliveryRadius = true
  api.extraBranches = [SERGELI]
  await page.addInitScript(
    ({ key, address }) => localStorage.setItem(key, JSON.stringify({ state: { addresses: [address], selectedAddressId: 1 }, version: 1 })),
    { key: userStorageKey('address-storage'), address: ADDRESS },
  )

  // Home: nothing is delivered here, but the store can be collected from
  await page.goto('/')
  const nearby = page.getByRole('list', { name: 'Yaqin restoranlardan olib ketish' })
  await expect(nearby.getByRole('link')).toHaveCount(1)
  await expect(nearby.getByRole('link')).toContainText('Evos')
  await expect(nearby.getByRole('link')).toContainText('12 km')
  await nearby.getByRole('link').click()

  // The store's menu, then the cart
  await expect(page.getByRole('heading', { name: 'Evos', level: 1 })).toBeVisible()
  await page.getByRole('listitem').filter({ has: page.getByRole('heading', { name: 'Lavash', exact: true }) }).getByRole('button', { name: /^Qo'shish/ }).click()
  await pause(page)
  await page.getByRole('link', { name: /^Savat, \d+ ta taom/ }).click()
  await expect(page.getByRole('heading', { name: 'Savat', level: 1 })).toBeVisible()

  // Pickup only, with the reason; the branch is the nearest one, not the first
  const orderType = page.getByRole('group', { name: 'Buyurtma turi' })
  await expect(orderType.getByRole('button', { name: /^Yetkazib berish/ })).toBeDisabled()
  await expect(orderType.getByRole('button', { name: /^Yetkazib berish/ })).toContainText('Bu manzilga yetkazilmaydi')
  await expect(orderType.getByRole('button', { name: /^Olib ketish/ })).toHaveAttribute('aria-pressed', 'true')
  await expect(page.getByTestId('cart-out-of-area-note')).toContainText("Bu restoran tanlangan manzilingizga yetkazib bermaydi")
  await expect(page.getByLabel('Filialni tanlang')).toHaveValue('2')
  await expect(page.getByText('Sergeli, 7-mavze')).toBeVisible()
  // The server's own delivery rule was asked too, and refused the address
  expect(api.callsTo('GET', '/delivery/quote').every((call) => call.status === 422)).toBe(true)
  expect(api.callsTo('GET', '/delivery/quote').length).toBeGreaterThan(0)
  // The checkout list was asked for the address and answered without the store
  const [listCall] = api.callsTo('GET', '/stores').filter((call) => call.query.for === 'checkout')
  expect(listCall.query).toMatchObject({ lat: '41.19', lng: '69.01' })
  expect(listCall.status).toBe(200)

  // The server's preview prices it, and the order goes through as a pickup at that branch
  await expect(mainButton(page)).toContainText("25 000 so'm")
  await page.getByRole('button', { name: /^Buyurtma berish/ }).click()
  await expect(page.getByRole('heading', { name: 'Buyurtma qabul qilindi!' })).toBeVisible()

  const [placed] = api.callsTo('POST', '/orders')
  expect(placed.body).toMatchObject({ store_id: 1, type: 'pickup', branch_id: 2, latitude: null, longitude: null, expected_total: '25000.00' })
  expect(api.orders).toHaveLength(1)
  expect(api.orders[0]).toMatchObject({ order_type: 'pickup', branch_id: 2 })
  expect(api.unhandled).toEqual([])
})

// The list is narrowed by the branches' delivery radius, but a store with delivery zones is routed by its zones
// (CreateOrderAction): a zone that reaches past the radius still delivers, and the cart must not take delivery away.
test('a zone that reaches past the radius: the store is not listed for the address, yet delivery is offered and ordered', async ({ page, api }) => {
  api.listByDeliveryRadius = true
  api.zoneRadiusKm = 25 // the address is 19 km from the branch, whose radius is 15 km
  await page.addInitScript(
    ({ key, address }) => localStorage.setItem(key, JSON.stringify({ state: { addresses: [address], selectedAddressId: 1 }, version: 1 })),
    { key: userStorageKey('address-storage'), address: ADDRESS },
  )

  // Reached by its link (the lists narrowed to the address do not hold the store)
  await page.goto(`/store/${api.store.uuid}`)
  await expect(page.getByRole('heading', { name: 'Evos', level: 1 })).toBeVisible()
  await page.getByRole('listitem').filter({ has: page.getByRole('heading', { name: 'Lavash', exact: true }) }).getByRole('button', { name: /^Qo'shish/ }).click()
  await pause(page)
  await page.getByRole('link', { name: /^Savat, \d+ ta taom/ }).click()
  await expect(page.getByRole('heading', { name: 'Savat', level: 1 })).toBeVisible()

  const orderType = page.getByRole('group', { name: 'Buyurtma turi' })
  await expect(page.getByText(/Yetkazib berish: 12.000\sso'm/)).toBeVisible()
  await expect(orderType.getByRole('button', { name: /^Yetkazib berish/ })).toBeEnabled()
  await expect(orderType.getByRole('button', { name: /^Yetkazib berish/ })).toHaveAttribute('aria-pressed', 'true')
  await expect(page.getByTestId('cart-out-of-area-note')).toHaveCount(0)
  const [listCall] = api.callsTo('GET', '/stores').filter((call) => call.query.for === 'checkout')
  expect(listCall.query).toMatchObject({ lat: '41.19', lng: '69.01' })

  await expect(mainButton(page)).toContainText("37 000 so'm") // 25 000 + 12 000
  await pause(page)
  await page.getByRole('button', { name: /^Buyurtma berish/ }).click()
  await expect(page.getByRole('heading', { name: 'Buyurtma qabul qilindi!' })).toBeVisible()

  const [placed] = api.callsTo('POST', '/orders')
  expect(placed.body).toMatchObject({ store_id: 1, type: 'delivery', latitude: 41.19, longitude: 69.01, branch_id: null })
  expect(api.orders[0]).toMatchObject({ order_type: 'delivery' })
  expect(api.unhandled).toEqual([])
})
