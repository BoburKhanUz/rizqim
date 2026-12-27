// The fixture server (server/server.mjs) over real HTTP and a real WebSocket.
import assert from 'node:assert/strict'
import { mkdtempSync, readdirSync, rmSync } from 'node:fs'
import { tmpdir } from 'node:os'
import { join } from 'node:path'
import { after, before, test } from 'node:test'
import { DEV_CODE, createSpikeServer, picture } from '../server/server.mjs'

const ORIGIN = 'https://localhost'
let spike
let base
let clock = Date.now()
const sent = []
const reports = mkdtempSync(join(tmpdir(), 'spike-reports-'))

before(async () => {
  spike = await createSpikeServer({
    env: {},
    graceS: 30,
    catalogSize: 40,
    now: () => clock,
    reportDir: reports,
    appId: 'uz.example.app',
    fcmServiceAccount: null,
  })
  base = `http://127.0.0.1:${await spike.listen()}`
})
after(async () => {
  await spike.close()
  rmSync(reports, { recursive: true, force: true })
})

const post = (path, body, headers = {}) => fetch(base + path, { method: 'POST', headers: { 'content-type': 'application/json', origin: ORIGIN, ...headers }, body: JSON.stringify(body) })
const signIn = async () => (await post('/spike/auth/phone/verify', { phone: '+998901234567', code: DEV_CODE })).json()

test('CORS: the app origin is allowed with its headers, any other origin gets nothing', async () => {
  const preflight = await fetch(`${base}/api/v1/user`, {
    method: 'OPTIONS',
    headers: { origin: ORIGIN, 'access-control-request-method': 'GET', 'access-control-request-headers': 'authorization,bypass-tunnel-reminder' },
  })
  assert.equal(preflight.status, 204)
  assert.equal(preflight.headers.get('access-control-allow-origin'), ORIGIN)
  assert.equal(preflight.headers.get('access-control-allow-headers'), 'authorization,bypass-tunnel-reminder')
  assert.equal(preflight.headers.get('access-control-allow-credentials'), null, 'Bearer only, no cookies')

  const other = await fetch(`${base}/spike/health`, { headers: { origin: 'https://evil.example' } })
  assert.equal(other.headers.get('access-control-allow-origin'), null)
})

test('the Mini App backend: Telegram sign-in with unsigned initData, a long catalogue with pictures', async () => {
  const initData = `query_id=X&user=${encodeURIComponent(JSON.stringify({ id: 555000111, first_name: 'Ali' }))}&auth_date=${Math.floor(Date.now() / 1000)}&hash=x`
  const login = await post('/api/v1/auth/telegram', { initData, init_data: initData })
  assert.equal(login.status, 200)
  const body = await login.json()
  const token = body.token ?? body.access_token ?? body.data?.token
  assert.ok(token, JSON.stringify(body).slice(0, 200))

  const feed = await fetch(`${base}/api/v1/catalog?view=cards&limit=50&lat=41.27&lng=69.2`, { headers: { authorization: `Bearer ${token}`, origin: ORIGIN } })
  assert.equal(feed.status, 200)
  const payload = await feed.json()
  const products = (payload.data ?? payload).products
  assert.equal(products.length, 40)
  assert.match(products[39].image_url, /^http:\/\/127\.0\.0\.1:\d+\/spike\/img\/40\.png$/)

  const image = await fetch(products[39].image_url)
  assert.equal(image.headers.get('content-type'), 'image/png')
  const bytes = Buffer.from(await image.arrayBuffer())
  assert.deepEqual([...bytes.subarray(0, 4)], [137, 80, 78, 71])
  assert.ok(bytes.length > 50_000, `a picture heavy enough to cost a decode, got ${bytes.length}`)
  assert.ok(picture(1).equals(picture(1)) && !picture(1).equals(picture(2)))
})

test('phone sign-in: dev code only', async () => {
  assert.equal((await post('/spike/auth/phone/send', { phone: '901234567' })).status, 422)
  assert.deepEqual(await (await post('/spike/auth/phone/send', { phone: '+998901234567' })).json(), { sent: true, dev_code: DEV_CODE })
  assert.equal((await post('/spike/auth/phone/verify', { phone: '+998901234567', code: '111111' })).status, 422)
  const pair = await signIn()
  assert.equal(pair.expires_in, 900)
  const me = await fetch(`${base}/spike/me`, { headers: { authorization: `Bearer ${pair.access_token}` } })
  assert.deepEqual(await me.json(), { phone: '+998901234567' })
  assert.equal((await fetch(`${base}/spike/me`, { headers: { authorization: 'Bearer nope' } })).status, 401)
})

test('refresh rotates; the old token works inside its grace and closes the session after it', async () => {
  const first = await signIn()
  const second = await (await post('/spike/auth/refresh', { refresh_token: first.refresh_token })).json()
  assert.notEqual(second.refresh_token, first.refresh_token)
  assert.equal(second.grace, false)

  clock += 29_000
  const again = await post('/spike/auth/refresh', { refresh_token: first.refresh_token })
  assert.equal(again.status, 200)
  const third = await again.json()
  assert.equal(third.grace, true)

  clock += 31_000 + 29_000
  const late = await post('/spike/auth/refresh', { refresh_token: first.refresh_token })
  assert.equal(late.status, 401)
  assert.equal((await late.json()).reason, 'refresh_reused')
  assert.equal((await post('/spike/auth/refresh', { refresh_token: third.refresh_token })).status, 401, 'the session is closed')
})

test('a refresh whose answer never arrives has still rotated the token', async () => {
  const first = await signIn()
  const controller = new AbortController()
  const hanging = post('/spike/auth/refresh', { refresh_token: first.refresh_token, delay_ms: 5000 }).catch(() => 'aborted')
  const request = fetch(`${base}/spike/auth/refresh`, { method: 'POST', signal: controller.signal, headers: { 'content-type': 'application/json' }, body: JSON.stringify({ refresh_token: first.refresh_token, delay_ms: 5000 }) }).catch(() => 'aborted')
  await new Promise((resolve) => setTimeout(resolve, 150))
  controller.abort()
  assert.equal(await request, 'aborted')
  void hanging
  const recovered = await post('/spike/auth/refresh', { refresh_token: first.refresh_token })
  assert.equal(recovered.status, 200)
  assert.equal((await recovered.json()).grace, true)
})

test('ETag: the second conditional request is a 304 and is counted', async () => {
  const first = await fetch(`${base}/spike/etag?id=t1`, { headers: { origin: ORIGIN } })
  assert.equal(first.status, 200)
  assert.equal(first.headers.get('access-control-expose-headers'), 'ETag')
  const tag = first.headers.get('etag')
  const second = await fetch(`${base}/spike/etag?id=t1`, { headers: { 'if-none-match': tag } })
  assert.equal(second.status, 304)
  assert.deepEqual(await (await fetch(`${base}/spike/etag/stats?id=t1`)).json(), { full: 1, notModified: 1 })
})

test('payment page: an intent link to this app only, for a well-formed id only', async () => {
  const uuid = '3f2b8c1e-9a4d-4e6f-8b7a-1c2d3e4f5a6b'
  const page = await fetch(`${base}/spike/pay/${uuid}`)
  assert.equal(page.status, 200)
  assert.equal(page.headers.get('referrer-policy'), 'no-referrer')
  const html = await page.text()
  assert.ok(html.includes(`href="intent://pay/${uuid}#Intent;scheme=rizqim;package=uz.example.app;end"`))
  assert.ok(!/src=/.test(html), 'no outside script or picture')

  assert.equal((await fetch(`${base}/spike/pay/${uuid}"><script>`)).status, 404)
  assert.equal((await fetch(`${base}/spike/pay/not-a-uuid`)).status, 404)

  await fetch(`${base}/spike/pay/${uuid}/ping?via=opened`, { method: 'POST' })
  await fetch(`${base}/spike/pay/${uuid}/ping?via=tap`, { method: 'POST' })
  await fetch(`${base}/spike/pay/${uuid}/ping?via=other`, { method: 'POST' })
  const stats = await (await fetch(`${base}/spike/pay/${uuid}/stats`)).json()
  assert.deepEqual(stats.via, ['tap'])
  assert.equal(stats.openedAt, clock)
})

test('push without a Firebase key says so instead of pretending', async () => {
  const answer = await post('/spike/push', { token: 'x'.repeat(40), order_uuid: '3f2b8c1e-9a4d-4e6f-8b7a-1c2d3e4f5a6b' })
  assert.equal(answer.status, 503)
  assert.deepEqual(await answer.json(), { reason: 'no_firebase' })
  assert.equal((await (await fetch(`${base}/spike/health`)).json()).push, false)
})

test('push with a key: the message carries notification and data, and its outcome is readable', async () => {
  const dir = mkdtempSync(join(tmpdir(), 'spike-key-'))
  const keyFile = join(dir, 'key.json')
  const { writeFileSync } = await import('node:fs')
  writeFileSync(keyFile, JSON.stringify({ project_id: 'p', client_email: 'e', token_uri: 'https://example.invalid/token', private_key: 'unused' }))
  const withKey = await createSpikeServer({ env: {}, fcmServiceAccount: keyFile, reportDir: reports, appId: 'uz.example.app', fcmSend: async (account, message) => { sent.push(message); return { ok: true, status: 200 } } })
  const url = `http://127.0.0.1:${await withKey.listen()}`
  try {
    const order = '3f2b8c1e-9a4d-4e6f-8b7a-1c2d3e4f5a6b'
    const answer = await fetch(`${url}/spike/push`, { method: 'POST', headers: { 'content-type': 'application/json' }, body: JSON.stringify({ token: 't'.repeat(40), order_uuid: order, delay_s: 0 }) })
    assert.equal(answer.status, 202)
    await new Promise((resolve) => setTimeout(resolve, 50))
    assert.deepEqual(await (await fetch(`${url}/spike/push/status?order_uuid=${order}`)).json(), { state: 'sent' })
    assert.deepEqual(sent[0].data, { order_uuid: order, type: 'order_status' })
    assert.ok(sent[0].notification.title)
    assert.equal(sent[0].android.notification.channel_id, 'orders')
  } finally {
    await withKey.close()
    rmSync(dir, { recursive: true, force: true })
  }
})

test('WebSocket: the app origin connects and gets a pong; another origin is refused', async () => {
  const wsBase = base.replace('http', 'ws')
  const messages = await new Promise((resolve, reject) => {
    const seen = []
    const socket = new WebSocket(`${wsBase}/app/spike?protocol=7`, { headers: { origin: ORIGIN } })
    socket.onerror = () => reject(new Error('socket error'))
    socket.onmessage = (event) => {
      const message = JSON.parse(event.data)
      seen.push(message.event)
      if (message.event === 'pusher:connection_established') socket.send(JSON.stringify({ event: 'pusher:ping', data: {} }))
      if (message.event === 'pusher:pong') {
        socket.close()
        resolve(seen)
      }
    }
  })
  assert.deepEqual(messages, ['pusher:connection_established', 'pusher:pong'])

  const refused = await new Promise((resolve) => {
    const socket = new WebSocket(`${wsBase}/app/spike`, { headers: { origin: 'https://evil.example' } })
    socket.onopen = () => resolve('open')
    socket.onerror = () => resolve('refused')
  })
  assert.equal(refused, 'refused')
})

test('reports are saved, oversized bodies are not', async () => {
  const saved = await post('/spike/report', { results: { cors: { status: 'pass' } } })
  assert.equal(saved.status, 201)
  assert.equal(readdirSync(reports).length, 1)
  const big = await post('/spike/report', { blob: 'x'.repeat(300 * 1024) }).catch(() => ({ status: 413 }))
  assert.equal(big.status, 413)
  assert.equal(readdirSync(reports).length, 1)
})
