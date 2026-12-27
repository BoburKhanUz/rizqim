// Fixture server of the C1-E experiment: everything the shell talks to, so that no probe depends on a real sign-in,
// a real payment provider or a real Reverb. No dependencies; state is in memory.
//
//   /api/v1/**            the Mini App's own e2e backend (fake-api.mjs, built by scripts/prepare-web.mjs from
//                         customer/miniapp/e2e/fakeApi.ts of HEAD) with a longer catalogue and pictures
//   /spike/auth/*         phone sign-in (dev code), rotating refresh token with a grace period
//   /spike/etag           a cacheable answer that counts its 200s and 304s
//   /spike/pay/<uuid>     the page a payment provider would send the customer back from
//   /spike/push           sends an FCM message (needs a service account; without one it says so)
//   /app/<key>            WebSocket, the Pusher protocol's first two messages, origin checked the way Reverb does
//
// Environment: PORT (8787), SPIKE_ALLOWED_ORIGINS (https://localhost), SPIKE_APP_ID, SPIKE_PAY_SCHEME (rizqim),
// SPIKE_REFRESH_GRACE_S (30), SPIKE_CATALOG_SIZE (60), SPIKE_FCM_SERVICE_ACCOUNT (path to the test project's key file),
// SPIKE_REPORT_DIR (server/reports).
import { createHash, createSign, randomUUID } from 'node:crypto'
import { mkdirSync, readFileSync, writeFileSync } from 'node:fs'
import { createServer } from 'node:http'
import { dirname, join } from 'node:path'
import { fileURLToPath, pathToFileURL } from 'node:url'
import { crc32, deflateSync } from 'node:zlib'

const here = dirname(fileURLToPath(import.meta.url))
const UUID = /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/
export const DEV_CODE = '000000'
const ACCESS_TTL_S = 900
const MAX_BODY = 256 * 1024

// A square picture with enough detail to cost a real decode (the catalogue of the fake has no photos)
export function picture(seed, size = 360) {
  const row = size * 3 + 1
  const raw = Buffer.alloc(row * size)
  let state = (seed * 2654435761) >>> 0
  for (let y = 0; y < size; y += 1) {
    for (let x = 0; x < size; x += 1) {
      state = (state * 1664525 + 1013904223) >>> 0
      const noise = state >>> 27
      const at = y * row + 1 + x * 3
      raw[at] = ((x * 255) / size + seed * 37 + noise) & 255
      raw[at + 1] = ((y * 255) / size + seed * 59 + noise) & 255
      raw[at + 2] = (((x + y) * 127) / size + seed * 83 + noise) & 255
    }
  }
  const chunk = (type, data) => {
    const body = Buffer.concat([Buffer.from(type), data])
    const out = Buffer.alloc(body.length + 8)
    out.writeUInt32BE(data.length, 0)
    body.copy(out, 4)
    out.writeUInt32BE(crc32(body) >>> 0, body.length + 4)
    return out
  }
  const header = Buffer.alloc(13)
  header.writeUInt32BE(size, 0)
  header.writeUInt32BE(size, 4)
  header.set([8, 2, 0, 0, 0], 8) // 8 bits, RGB
  return Buffer.concat([
    Buffer.from([137, 80, 78, 71, 13, 10, 26, 10]),
    chunk('IHDR', header),
    chunk('IDAT', deflateSync(raw, { level: 6 })),
    chunk('IEND', Buffer.alloc(0)),
  ])
}

// --- WebSocket (RFC 6455), text frames only ------------------------------------------------------------------------
function wsFrame(text) {
  const data = Buffer.from(text)
  const head = data.length < 126 ? Buffer.from([0x81, data.length]) : Buffer.from([0x81, 126, data.length >> 8, data.length & 255])
  return Buffer.concat([head, data])
}

function wsRead(buffer) {
  // → { opcode, text, rest } or null when the frame is not complete yet
  if (buffer.length < 2) return null
  const opcode = buffer[0] & 0x0f
  const masked = (buffer[1] & 0x80) !== 0
  let length = buffer[1] & 0x7f
  let offset = 2
  if (length === 126) {
    if (buffer.length < 4) return null
    length = buffer.readUInt16BE(2)
    offset = 4
  } else if (length === 127) {
    return { opcode: 8, text: '', rest: Buffer.alloc(0) } // nothing here sends such frames: close
  }
  const maskAt = offset
  if (masked) offset += 4
  if (buffer.length < offset + length) return null
  const data = Buffer.from(buffer.subarray(offset, offset + length))
  if (masked) for (let i = 0; i < data.length; i += 1) data[i] ^= buffer[maskAt + (i % 4)]
  return { opcode, text: data.toString('utf8'), rest: buffer.subarray(offset + length) }
}

// --- FCM HTTP v1 (firebase.google.com/docs/cloud-messaging/send/v1-api) ----------------------------------------------
async function fcmSend(account, message) {
  const b64 = (value) => Buffer.from(JSON.stringify(value)).toString('base64url')
  const now = Math.floor(Date.now() / 1000)
  const unsigned = `${b64({ alg: 'RS256', typ: 'JWT' })}.${b64({
    iss: account.client_email,
    scope: 'https://www.googleapis.com/auth/firebase.messaging',
    aud: account.token_uri,
    iat: now,
    exp: now + 600,
  })}`
  const assertion = `${unsigned}.${createSign('RSA-SHA256').update(unsigned).sign(account.private_key, 'base64url')}`
  const grant = await fetch(account.token_uri, {
    method: 'POST',
    headers: { 'content-type': 'application/x-www-form-urlencoded' },
    body: new URLSearchParams({ grant_type: 'urn:ietf:params:oauth:grant-type:jwt-bearer', assertion }),
  })
  if (!grant.ok) return { ok: false, status: grant.status, error: 'token_refused' }
  const { access_token: accessToken } = await grant.json()
  const sent = await fetch(`https://fcm.googleapis.com/v1/projects/${account.project_id}/messages:send`, {
    method: 'POST',
    headers: { authorization: `Bearer ${accessToken}`, 'content-type': 'application/json' },
    body: JSON.stringify({ message }),
  })
  const body = await sent.json().catch(() => ({}))
  return sent.ok ? { ok: true, status: sent.status } : { ok: false, status: sent.status, error: body?.error?.status || 'send_refused' }
}

export async function createSpikeServer(options = {}) {
  const env = options.env || process.env
  const allowedOrigins = (options.allowedOrigins || env.SPIKE_ALLOWED_ORIGINS || 'https://localhost').split(',').map((origin) => origin.trim()).filter(Boolean)
  const appId = options.appId || env.SPIKE_APP_ID || JSON.parse(readFileSync(join(here, '../capacitor.base.json'), 'utf8')).appId
  const payScheme = options.payScheme || env.SPIKE_PAY_SCHEME || 'rizqim'
  const graceS = Number(options.graceS ?? env.SPIKE_REFRESH_GRACE_S ?? 30)
  const catalogSize = Number(options.catalogSize ?? env.SPIKE_CATALOG_SIZE ?? 60)
  const reportDir = options.reportDir || env.SPIKE_REPORT_DIR || join(here, 'reports')
  const now = options.now || (() => Date.now())
  const fcmAccountPath = options.fcmServiceAccount ?? env.SPIKE_FCM_SERVICE_ACCOUNT
  const fcmAccount = fcmAccountPath ? JSON.parse(readFileSync(fcmAccountPath, 'utf8')) : null
  const send = options.fcmSend || fcmSend

  const { FakeApi } = await import(options.fakeApiUrl || pathToFileURL(join(here, 'fake-api.mjs')).href)
  const api = new FakeApi()
  let publicBase = options.publicBase || ''
  const growCatalogue = () => {
    const template = api.products[0]
    for (let n = api.products.length + 1; n <= catalogSize; n += 1) {
      const tail = String(n).padStart(12, '0')
      api.products.push({
        ...template,
        id: n,
        uuid: `a0000000-0000-4000-8000-${tail}`,
        name: `Taom ${n}`,
        variants: template.variants.map((variant) => ({ ...variant, id: n, uuid: `b0000000-0000-4000-8000-${tail}`, product_id: n })),
      })
    }
  }
  growCatalogue()
  const withPictures = (base) => {
    api.products.forEach((product, index) => {
      product.image_url = `${base}/spike/img/${index + 1}.png`
    })
  }

  // --- sessions ---
  const sessions = new Map() // id → { phone, current }
  const refreshTokens = new Map() // token → { session, supersededAt: number | null }
  const accessTokens = new Map() // token → { session, expiresAt }
  const issue = (sessionId) => {
    const session = sessions.get(sessionId)
    const refresh = `r_${randomUUID()}`
    const access = `a_${randomUUID()}`
    if (session.current) refreshTokens.get(session.current).supersededAt = now()
    session.current = refresh
    refreshTokens.set(refresh, { session: sessionId, supersededAt: null })
    accessTokens.set(access, { session: sessionId, expiresAt: now() + ACCESS_TTL_S * 1000 })
    return { access_token: access, refresh_token: refresh, expires_in: ACCESS_TTL_S }
  }

  const etags = new Map() // id → { full, notModified }
  const pays = new Map() // uuid → { openedAt, via: [] }
  const pushes = new Map() // order uuid → { state, error? }
  const timers = new Set()
  const sockets = new Set()

  const cors = (req, res) => {
    const origin = req.headers.origin
    res.setHeader('Vary', 'Origin')
    if (origin && allowedOrigins.includes(origin)) {
      res.setHeader('Access-Control-Allow-Origin', origin)
      res.setHeader('Access-Control-Expose-Headers', 'ETag')
      return true
    }
    return false
  }
  const json = (res, status, body, headers = {}) => {
    res.writeHead(status, { 'content-type': 'application/json; charset=utf-8', 'cache-control': 'no-store', ...headers })
    res.end(JSON.stringify(body))
  }
  const readJson = (req) => new Promise((resolve, reject) => {
    const chunks = []
    let size = 0
    req.on('data', (chunk) => {
      size += chunk.length
      if (size > MAX_BODY) {
        reject(Object.assign(new Error('too large'), { status: 413 }))
        req.destroy()
        return
      }
      chunks.push(chunk)
    })
    req.on('end', () => {
      if (size === 0) return resolve(null)
      try {
        resolve(JSON.parse(Buffer.concat(chunks).toString('utf8')))
      } catch {
        reject(Object.assign(new Error('not json'), { status: 400 }))
      }
    })
    req.on('error', reject)
  })
  const later = (ms, fn) => {
    const timer = setTimeout(() => {
      timers.delete(timer)
      fn()
    }, ms)
    timers.add(timer)
  }

  const payPage = (uuid) => {
    const intent = `intent://pay/${uuid}#Intent;scheme=${payScheme};package=${appId};end`
    return `<!doctype html>
<html lang="uz"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="referrer" content="no-referrer"><title>To'lov</title>
<style>body{font:18px/1.4 system-ui,sans-serif;margin:0;padding:32px 20px;text-align:center}
a{display:block;margin:28px auto;padding:18px;border-radius:14px;background:#0a7d4f;color:#fff;font-weight:700;text-decoration:none;max-width:420px}
p{color:#555}</style></head>
<body><h1>Sinov to'lov sahifasi</h1>
<p>Ilovaga o'zi qaytmasa, tugmani bosing.<br>Если не вернулось само, нажмите кнопку.<br>If it does not return by itself, press the button.</p>
<a id="back" href="${intent}">Ilovaga qaytish · Вернуться · Back to the app</a>
<script>
var ping = function (via) { try { navigator.sendBeacon('/spike/pay/${uuid}/ping?via=' + via) } catch (e) {} }
ping('opened')
document.getElementById('back').addEventListener('click', function () { ping('tap') })
setTimeout(function () { ping('auto'); location.href = ${JSON.stringify(intent)} }, 700)
</script></body></html>`
  }

  const handleSpike = async (req, res, url) => {
    const path = url.pathname
    const method = req.method

    if (method === 'GET' && path === '/spike/health') return json(res, 200, { ok: true, time: now(), grace_s: graceS, push: fcmAccount !== null })

    if (method === 'POST' && path === '/spike/auth/phone/send') {
      const body = await readJson(req)
      if (!/^\+998\d{9}$/.test(String(body?.phone || ''))) return json(res, 422, { reason: 'phone_invalid' })
      return json(res, 200, { sent: true, dev_code: DEV_CODE })
    }
    if (method === 'POST' && path === '/spike/auth/phone/verify') {
      const body = await readJson(req)
      if (!/^\+998\d{9}$/.test(String(body?.phone || ''))) return json(res, 422, { reason: 'phone_invalid' })
      if (body.code !== DEV_CODE) return json(res, 422, { reason: 'code_invalid' })
      const id = randomUUID()
      sessions.set(id, { phone: body.phone, current: null })
      return json(res, 200, issue(id))
    }
    if (method === 'POST' && path === '/spike/auth/refresh') {
      const body = await readJson(req)
      const record = refreshTokens.get(String(body?.refresh_token || ''))
      if (!record || !sessions.has(record.session)) return json(res, 401, { reason: 'refresh_invalid' })
      const grace = record.supersededAt !== null
      if (grace && now() - record.supersededAt > graceS * 1000) {
        // A token used again after its grace: the session is closed for everyone holding it
        sessions.delete(record.session)
        return json(res, 401, { reason: 'refresh_reused' })
      }
      const pair = issue(record.session) // the rotation happens now, whether or not the answer arrives
      const delay = Math.min(Math.max(Number(body.delay_ms) || 0, 0), 20_000)
      const answer = () => !res.destroyed && json(res, 200, { ...pair, grace })
      return delay > 0 ? later(delay, answer) : answer()
    }
    if (method === 'GET' && path === '/spike/me') {
      const token = String(req.headers.authorization || '').replace(/^Bearer /, '')
      const record = accessTokens.get(token)
      if (!record || record.expiresAt < now() || !sessions.has(record.session)) return json(res, 401, { reason: 'unauthenticated' })
      return json(res, 200, { phone: sessions.get(record.session).phone })
    }

    if (method === 'GET' && path === '/spike/etag') {
      const id = url.searchParams.get('id') || ''
      const counter = etags.get(id) || { full: 0, notModified: 0 }
      etags.set(id, counter)
      const tag = `"spike-${createHash('sha1').update(id).digest('hex').slice(0, 12)}"`
      const headers = { ETag: tag, 'cache-control': 'no-cache' }
      if (req.headers['if-none-match'] === tag) {
        counter.notModified += 1
        res.writeHead(304, headers)
        return res.end()
      }
      counter.full += 1
      return json(res, 200, { id, payload: 'x'.repeat(2048) }, headers)
    }
    if (method === 'GET' && path === '/spike/etag/stats') return json(res, 200, etags.get(url.searchParams.get('id') || '') || { full: 0, notModified: 0 })

    const pay = /^\/spike\/pay\/([^/]+)(\/ping|\/stats)?$/.exec(path)
    if (pay) {
      const uuid = pay[1]
      if (!UUID.test(uuid)) return json(res, 404, { reason: 'not_found' })
      const record = pays.get(uuid) || { openedAt: null, via: [] }
      pays.set(uuid, record)
      if (pay[2] === '/stats' && method === 'GET') return json(res, 200, record)
      if (pay[2] === '/ping' && method === 'POST') {
        const via = url.searchParams.get('via')
        if (via === 'opened') record.openedAt = now()
        else if (via === 'auto' || via === 'tap') record.via.push(via)
        res.writeHead(204)
        return res.end()
      }
      if (!pay[2] && method === 'GET') {
        res.writeHead(200, { 'content-type': 'text/html; charset=utf-8', 'cache-control': 'no-store', 'referrer-policy': 'no-referrer' })
        return res.end(payPage(uuid))
      }
    }

    if (method === 'POST' && path === '/spike/push') {
      const body = await readJson(req)
      if (!fcmAccount) return json(res, 503, { reason: 'no_firebase' })
      if (typeof body?.token !== 'string' || body.token.length < 20 || !UUID.test(String(body.order_uuid))) return json(res, 422, { reason: 'invalid' })
      const delay = Math.min(Math.max(Number(body.delay_s) || 0, 0), 120)
      pushes.set(body.order_uuid, { state: 'scheduled' })
      later(delay * 1000, async () => {
        const result = await send(fcmAccount, {
          token: body.token,
          notification: { title: 'Rizqim sinov', body: 'Buyurtma holati: bosing · Нажмите · Tap' },
          data: { order_uuid: body.order_uuid, type: 'order_status' },
          android: { priority: 'HIGH', notification: { channel_id: 'orders' } },
        }).catch(() => ({ ok: false, error: 'network' }))
        pushes.set(body.order_uuid, result.ok ? { state: 'sent' } : { state: 'failed', error: `${result.status || ''} ${result.error || ''}`.trim() })
      })
      return json(res, 202, { state: 'scheduled', delay_s: delay })
    }
    if (method === 'GET' && path === '/spike/push/status') return json(res, 200, pushes.get(url.searchParams.get('order_uuid') || '') || { state: 'unknown' })

    if (method === 'POST' && path === '/spike/report') {
      const body = await readJson(req)
      if (!body || typeof body !== 'object') return json(res, 422, { reason: 'invalid' })
      mkdirSync(reportDir, { recursive: true })
      const name = `${new Date(now()).toISOString().replace(/[:.]/g, '-')}-${randomUUID().slice(0, 8)}.json`
      writeFileSync(join(reportDir, name), JSON.stringify(body, null, 2))
      return json(res, 201, { saved: name })
    }

    const img = /^\/spike\/img\/(\d{1,4})\.png$/.exec(path)
    if (img && method === 'GET') {
      res.writeHead(200, { 'content-type': 'image/png', 'cache-control': 'public, max-age=86400' })
      return res.end(picture(Number(img[1])))
    }

    return json(res, 404, { reason: 'not_found' })
  }

  const server = createServer(async (req, res) => {
    try {
      const url = new URL(req.url, 'http://fixture')
      if (!publicBase) {
        publicBase = `${req.headers['x-forwarded-proto'] || 'http'}://${req.headers.host}`
        withPictures(publicBase)
      }
      const allowed = cors(req, res)
      if (req.method === 'OPTIONS') {
        if (allowed) {
          res.setHeader('Access-Control-Allow-Methods', 'GET, POST, PUT, PATCH, DELETE')
          res.setHeader('Access-Control-Allow-Headers', req.headers['access-control-request-headers'] || 'authorization, content-type')
          res.setHeader('Access-Control-Max-Age', '7200')
        }
        res.writeHead(204)
        return res.end()
      }
      if (url.pathname.startsWith('/api/v1/')) {
        const body = req.method === 'GET' || req.method === 'HEAD' ? null : await readJson(req)
        const reply = api.handle(
          req.method,
          url.pathname.replace(/^\/api\/v1/, ''),
          Object.fromEntries(url.searchParams),
          body,
          req.headers.authorization || null,
          req.headers['idempotency-key'] || null,
        )
        // The fake records every call for its tests; a server that runs for days must not keep them
        api.calls.length = 0
        api.unhandled.length = 0
        return json(res, reply.status, reply.body)
      }
      if (url.pathname.startsWith('/spike/')) return await handleSpike(req, res, url)
      return json(res, 404, { reason: 'not_found' })
    } catch (error) {
      if (!res.headersSent) json(res, error.status || 500, { reason: error.status ? error.message : 'server_error' })
      else res.destroy()
    }
  })

  server.on('upgrade', (req, socket) => {
    const key = req.headers['sec-websocket-key']
    const origin = req.headers.origin
    if (!/^\/app\/[\w-]+/.test(req.url || '') || !key) {
      socket.end('HTTP/1.1 404 Not Found\r\n\r\n')
      return
    }
    if (!origin || !allowedOrigins.includes(origin)) {
      // What Reverb does with an origin outside allowed_origins
      socket.end('HTTP/1.1 403 Forbidden\r\n\r\n')
      return
    }
    const accept = createHash('sha1').update(`${key}258EAFA5-E914-47DA-95CA-C5AB0DC85B11`).digest('base64')
    socket.write(`HTTP/1.1 101 Switching Protocols\r\nUpgrade: websocket\r\nConnection: Upgrade\r\nSec-WebSocket-Accept: ${accept}\r\n\r\n`)
    sockets.add(socket)
    socket.on('close', () => sockets.delete(socket))
    socket.on('error', () => socket.destroy())
    socket.write(wsFrame(JSON.stringify({ event: 'pusher:connection_established', data: JSON.stringify({ socket_id: `${process.pid}.${sockets.size}`, activity_timeout: 30 }) })))
    let pending = Buffer.alloc(0)
    socket.on('data', (chunk) => {
      pending = Buffer.concat([pending, chunk])
      for (let frame = wsRead(pending); frame; frame = wsRead(pending)) {
        pending = frame.rest
        if (frame.opcode === 8) return socket.end(Buffer.from([0x88, 0]))
        if (frame.opcode === 9) socket.write(Buffer.from([0x8a, 0]))
        if (frame.opcode !== 1) continue
        let message = null
        try {
          message = JSON.parse(frame.text)
        } catch {
          continue
        }
        if (message?.event === 'pusher:ping') socket.write(wsFrame(JSON.stringify({ event: 'pusher:pong', data: '{}' })))
      }
    })
  })

  return {
    server,
    api,
    listen: (port = 0, host = '127.0.0.1') => new Promise((resolve) => server.listen(port, host, () => resolve(server.address().port))),
    close: () => new Promise((resolve) => {
      for (const timer of timers) clearTimeout(timer)
      for (const socket of sockets) socket.destroy()
      server.closeAllConnections?.()
      server.close(() => resolve())
    }),
  }
}

if (process.argv[1] && import.meta.url === pathToFileURL(process.argv[1]).href) {
  const spike = await createSpikeServer()
  const port = await spike.listen(Number(process.env.PORT) || 8787, process.env.HOST || '0.0.0.0')
  console.log(`spike fixture server on :${port}`)
  const stop = () => spike.close().then(() => process.exit(0))
  process.on('SIGINT', stop)
  process.on('SIGTERM', stop)
}
