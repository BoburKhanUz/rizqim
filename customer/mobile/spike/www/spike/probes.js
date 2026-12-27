// The probes of the experiment. Each returns { status, value, unit, detail } and records the steps it really took
// with step(); core.js refuses a green without them. A probe never decides to be green by a missing error alone.
import {
  COLD_SAMPLES, band, coldStartVerdict, deviceClass, fontVerdict, insetsVerdict, keyboardVerdict, median, parsePayLink,
  perfVerdicts, refreshKillVerdict, webViewMajor,
} from './core.js'

const MIN_WEBVIEW = 111
const DEV_PHONE = '+998901234567'
const TOKEN_KEY = 'spike_refresh'
const CHANNEL = 'orders'

const blocked = (reason) => ({ status: 'blocked', reason })
const fail = (detail, value, unit) => ({ status: 'fail', detail, ...(Number.isFinite(value) ? { value, unit } : {}) })
const idle = (detail) => ({ status: 'idle', detail })
const sleep = (ms) => new Promise((resolve) => setTimeout(resolve, ms))
const frames = (count = 2) => new Promise((resolve) => {
  const next = (left) => requestAnimationFrame((time) => (left <= 1 ? resolve(time) : next(left - 1)))
  next(count)
})
const ms = (since) => Math.round(performance.now() - since)

const NOT_IN_APP = 'not inside the app (no native bridge)'
const NO_SERVER = 'this build has no fixture server address (SPIKE_SERVER_URL)'

async function request(ctx, path, { method = 'GET', body, token, signal } = {}) {
  const response = await fetch(ctx.server + path, {
    method,
    signal,
    headers: { ...(body ? { 'Content-Type': 'application/json' } : {}), Accept: 'application/json', ...(token ? { Authorization: `Bearer ${token}` } : {}) },
    body: body ? JSON.stringify(body) : undefined,
  })
  const data = await response.json().catch(() => null)
  return { status: response.status, data }
}

// One event of a plugin, or null after the timeout. The listener is always removed.
async function once(plugin, event, timeoutMs, accept = () => true) {
  let handle
  let timer
  try {
    return await new Promise((resolve) => {
      timer = setTimeout(() => resolve(null), timeoutMs)
      Promise.resolve(plugin.addListener(event, (payload) => accept(payload) && resolve(payload ?? {}))).then((h) => {
        handle = h
      })
    })
  } finally {
    clearTimeout(timer)
    await handle?.remove?.()
  }
}

const secure = (ctx) => ({
  get: async () => (await ctx.native.Secure.internalGetItem({ prefixedKey: TOKEN_KEY })).data ?? null,
  set: (data) => ctx.native.Secure.internalSetItem({ prefixedKey: TOKEN_KEY, data }),
  remove: () => ctx.native.Secure.internalRemoveItem({ prefixedKey: TOKEN_KEY }),
})

// The process that runs now was started after `since` (wall clock): the app really was ended in between
async function bornAfter(ctx, since) {
  const device = await ctx.device()
  return Date.now() - device.sinceProcessStartMs > since - 1000
}

function cssInsets() {
  const probe = document.createElement('div')
  probe.style.cssText = 'position:fixed;visibility:hidden;padding:env(safe-area-inset-top,0px) env(safe-area-inset-right,0px) env(safe-area-inset-bottom,0px) env(safe-area-inset-left,0px)'
  document.body.appendChild(probe)
  const style = getComputedStyle(probe)
  const env = { top: parseFloat(style.paddingTop) || 0, bottom: parseFloat(style.paddingBottom) || 0 }
  probe.remove()
  const root = getComputedStyle(document.documentElement)
  const cssVar = { top: parseFloat(root.getPropertyValue('--safe-area-inset-top')) || 0, bottom: parseFloat(root.getPropertyValue('--safe-area-inset-bottom')) || 0 }
  return { env, cssVar }
}

// How much larger than asked the page's text is really laid out (1 = as written in the CSS)
function textRatio() {
  const sample = 'mmmmmmmmmmmmmmmmmmmm'
  const span = document.createElement('span')
  span.textContent = sample
  span.style.cssText = 'position:absolute;visibility:hidden;white-space:nowrap;font:400 16px monospace'
  const plain = span.cloneNode(true)
  plain.style.cssText += ';-webkit-text-size-adjust:none;text-size-adjust:none'
  document.body.append(span, plain)
  const laidOut = span.getBoundingClientRect().width
  const unadjusted = plain.getBoundingClientRect().width
  span.remove()
  plain.remove()
  const canvas = document.createElement('canvas').getContext('2d')
  canvas.font = '400 16px monospace'
  const drawn = canvas.measureText(sample).width
  const ratios = [laidOut / drawn, laidOut / unadjusted].filter(Number.isFinite)
  return ratios.length ? Math.max(...ratios) : NaN
}

export const PROBES = [
  // ---------------------------------------------------------------- automatic
  {
    id: 'shell', requires: ['origin', 'platform', 'webview'],
    async run(ctx) {
      if (!ctx.native.available()) return blocked(NOT_IN_APP)
      if (location.origin !== 'https://localhost') return fail(`origin is ${location.origin}`)
      ctx.step('origin')
      const platform = window.Capacitor.getPlatform()
      if (platform !== 'android') return fail(`platform is ${platform}`)
      ctx.step('platform')
      const device = await ctx.device()
      const major = webViewMajor(device.webViewVersion) ?? webViewMajor(navigator.userAgent)
      if (major === null) return fail('WebView version unknown')
      ctx.step('webview')
      if (major < MIN_WEBVIEW) return fail(`WebView ${major} is older than ${MIN_WEBVIEW}`, major, 'v')
      return { status: 'pass', value: major, unit: 'v', detail: `https://localhost, ${device.webViewPackage} ${device.webViewVersion}, target API ${device.targetSdk}` }
    },
  },
  {
    id: 'csp', requires: ['policy-enforced', 'bridge-call'],
    async run(ctx) {
      // The page's own policy must be at work, otherwise this says nothing about the bridge under a policy
      await sleep(0) // a task of its own: not inside whatever the native side is evaluating right now
      let evalBlocked = false
      try {
        // eslint-disable-next-line no-new-func
        new Function('return 1')()
      } catch {
        evalBlocked = true
      }
      const violation = new Promise((resolve) => {
        const timer = setTimeout(() => resolve(false), 1500)
        document.addEventListener('securitypolicyviolation', () => {
          clearTimeout(timer)
          resolve(true)
        }, { once: true })
      })
      const inline = document.createElement('script')
      inline.textContent = 'window.__spikeInlineRan = true'
      document.head.appendChild(inline)
      inline.remove()
      const reported = await violation
      if (!evalBlocked || !reported || window.__spikeInlineRan) return fail(`the policy is not enforced (eval blocked: ${evalBlocked}, inline script reported: ${reported})`)
      ctx.step('policy-enforced')
      if (!ctx.native.available()) return blocked(NOT_IN_APP)
      const started = performance.now()
      const answer = await ctx.native.Device.sinceProcessStart()
      if (!Number.isFinite(answer?.ms)) return fail('the native call returned no number')
      ctx.step('bridge-call')
      return { status: 'pass', value: ms(started), unit: 'ms', detail: 'script-src \'self\', no eval, no inline: a native call still answers' }
    },
  },
  {
    id: 'cors', requires: ['preflight', 'answer'],
    async run(ctx) {
      if (!ctx.server) return blocked(NO_SERVER)
      // The same two calls the Mini App starts with; a JSON POST and an Authorization header both need a preflight
      const initData = `query_id=SPIKE&user=${encodeURIComponent(JSON.stringify({ id: 555000111, first_name: 'Ali' }))}&auth_date=${Math.floor(Date.now() / 1000)}&hash=spike`
      const login = await request(ctx, '/api/v1/auth/telegram', { method: 'POST', body: { initData } })
      const token = login.data?.data?.token ?? login.data?.token
      if (login.status !== 200 || !token) return fail(`sign-in answered ${login.status}`)
      ctx.step('preflight')
      const started = performance.now()
      const user = await request(ctx, '/api/v1/user', { token })
      if (user.status !== 200) return fail(`GET /user answered ${user.status}`)
      ctx.step('answer')
      return { status: 'pass', value: ms(started), unit: 'ms', detail: `${location.origin} → ${ctx.server}` }
    },
  },
  {
    id: 'cache304', requires: ['first', 'second', 'server-saw-304'],
    async run(ctx) {
      if (!ctx.server) return blocked(NO_SERVER)
      const id = crypto.randomUUID()
      const first = await fetch(`${ctx.server}/spike/etag?id=${id}`)
      const firstBody = await first.text()
      if (first.status !== 200 || !first.headers.get('ETag')) return fail(`first answer ${first.status}, ETag readable: ${first.headers.get('ETag') !== null}`)
      ctx.step('first')
      const started = performance.now()
      const second = await fetch(`${ctx.server}/spike/etag?id=${id}`)
      const secondBody = await second.text()
      const took = ms(started)
      if (second.status !== 200 || secondBody !== firstBody) return fail(`second answer ${second.status}, same body: ${secondBody === firstBody}`)
      ctx.step('second')
      const stats = (await request(ctx, `/spike/etag/stats?id=${id}`)).data
      if (stats?.full !== 1 || stats?.notModified !== 1) return fail(`the server saw ${stats?.full} full and ${stats?.notModified} conditional requests: the WebView did not revalidate with If-None-Match`, took, 'ms')
      ctx.step('server-saw-304')
      return { status: 'pass', value: took, unit: 'ms', detail: 'second request was a 304 on the wire and a full body in the page' }
    },
  },
  {
    id: 'realtime', requires: ['open', 'established', 'pong'],
    async run(ctx) {
      if (!ctx.server) return blocked(NO_SERVER)
      const url = `${ctx.server.replace(/^http/, 'ws')}/app/spike?protocol=7`
      return new Promise((resolve) => {
        let pingAt = 0
        const socket = new WebSocket(url)
        const done = (result) => {
          socket.close()
          resolve(result)
        }
        socket.onopen = () => ctx.step('open')
        socket.onerror = () => done(fail(`the socket to ${url} was refused`))
        socket.onmessage = (event) => {
          let message = null
          try {
            message = JSON.parse(event.data)
          } catch {
            return
          }
          if (message.event === 'pusher:connection_established') {
            ctx.step('established')
            pingAt = performance.now()
            socket.send(JSON.stringify({ event: 'pusher:ping', data: {} }))
          } else if (message.event === 'pusher:pong') {
            ctx.step('pong')
            done({ status: 'pass', value: ms(pingAt), unit: 'ms', detail: `Pusher protocol from ${location.origin} (the fixture server checks the origin as Reverb does)` })
          }
        }
      })
    },
  },
  {
    id: 'keystore', requires: ['written', 'read-back', 'removed'],
    async run(ctx) {
      if (!ctx.native.available()) return blocked(NOT_IN_APP)
      const key = 'spike_selftest'
      const value = crypto.randomUUID()
      const started = performance.now()
      await ctx.native.Secure.internalSetItem({ prefixedKey: key, data: value })
      ctx.step('written')
      const read = (await ctx.native.Secure.internalGetItem({ prefixedKey: key })).data
      if (read !== value) return fail('the value read back differs from the value written')
      ctx.step('read-back')
      const took = ms(started)
      await ctx.native.Secure.internalRemoveItem({ prefixedKey: key })
      if ((await ctx.native.Secure.internalGetItem({ prefixedKey: key })).data != null) return fail('the value is still there after removal')
      ctx.step('removed')
      return { status: 'pass', value: took, unit: 'ms', detail: 'write + read through the Android Keystore (@aparajita/capacitor-secure-storage)' }
    },
  },
  {
    id: 'insets', requires: ['native-numbers', 'css-read'],
    async run(ctx) {
      if (!ctx.native.available()) return blocked(NOT_IN_APP)
      await sleep(600) // Capacitor writes its --safe-area-inset-* variables after the page has loaded
      const device = await ctx.device()
      if (!device.systemBars) return fail('the system reported no insets')
      ctx.step('native-numbers')
      const { env, cssVar } = cssInsets()
      ctx.step('css-read')
      return insetsVerdict(device, env, cssVar)
    },
  },
  {
    id: 'oldWebView', requires: ['shown'],
    async run(ctx) {
      const major = webViewMajor(navigator.userAgent)
      // This page can only run where the WebView is new enough; the message itself is checked on an emulator image
      // with an old WebView (check.sh) or seen by eye on an old phone
      return blocked(`WebView ${major ?? '?'} ≥ ${MIN_WEBVIEW} on this phone: the "update WebView" page cannot appear here`)
    },
  },

  // ---------------------------------------------------------------- by hand, in this order
  {
    id: 'session', manual: true, timeoutMs: 60000, requires: ['signed-in', 'token-stored', 'killed', 'token-read', 'refreshed'],
    async run(ctx) {
      if (!ctx.native.available()) return blocked(NOT_IN_APP)
      if (!ctx.server) return blocked(NO_SERVER)
      const flow = ctx.flow.get()
      const store = secure(ctx)

      if (flow?.id !== 'session') {
        const started = performance.now()
        const sent = await request(ctx, '/spike/auth/phone/send', { method: 'POST', body: { phone: DEV_PHONE } })
        if (sent.status !== 200) return fail(`send answered ${sent.status}`)
        const verified = await request(ctx, '/spike/auth/phone/verify', { method: 'POST', body: { phone: DEV_PHONE, code: sent.data.dev_code } })
        if (verified.status !== 200 || !verified.data?.refresh_token) return fail(`verify answered ${verified.status}`)
        const me = await request(ctx, '/spike/me', { token: verified.data.access_token })
        if (me.status !== 200) return fail(`the new session was refused (${me.status})`)
        ctx.step('signed-in')
        await store.set(verified.data.refresh_token)
        if ((await store.get()) !== verified.data.refresh_token) return fail('the refresh token was not stored')
        ctx.step('token-stored')
        ctx.flow.set({ id: 'session', steps: ctx.steps, killAt: Date.now(), signInMs: ms(started) })
        ctx.ui.say('closing')
        await ctx.native.Device.kill({ delayMs: 2500 })
        return { status: 'continues' }
      }

      if (!(await bornAfter(ctx, flow.killAt))) return idle('the app was not closed in between')
      ctx.step('killed')
      const started = performance.now()
      const token = await store.get()
      if (!token) return fail('the refresh token is gone after the app was closed')
      ctx.step('token-read')
      const refreshed = await request(ctx, '/spike/auth/refresh', { method: 'POST', body: { refresh_token: token } })
      if (refreshed.status !== 200) return fail(`refresh answered ${refreshed.status}`)
      await store.set(refreshed.data.refresh_token)
      const me = await request(ctx, '/spike/me', { token: refreshed.data.access_token })
      if (me.status !== 200) return fail(`the restored session was refused (${me.status})`)
      ctx.step('refreshed')
      return { status: 'pass', value: ms(started), unit: 'ms', detail: `signed in in ${flow.signInMs} ms; after the kill: token from the Keystore, refresh, /me` }
    },
  },
  {
    id: 'refreshKill', manual: true, timeoutMs: 60000, requires: ['refresh-sent', 'killed', 'old-token-reused'],
    async run(ctx) {
      if (!ctx.native.available()) return blocked(NOT_IN_APP)
      if (!ctx.server) return blocked(NO_SERVER)
      const flow = ctx.flow.get()
      const store = secure(ctx)
      const token = await store.get()
      if (!token) return idle('no session: run the sign-in probe first')
      const graceS = (await request(ctx, '/spike/health')).data?.grace_s ?? 30

      if (flow?.id !== 'refreshKill') {
        // The server rotates the token at once and holds its answer back: the app is ended before the new token arrives
        fetch(`${ctx.server}/spike/auth/refresh`, { method: 'POST', keepalive: true, headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ refresh_token: token, delay_ms: 15000 }) }).catch(() => {})
        ctx.step('refresh-sent')
        await sleep(1500)
        ctx.flow.set({ id: 'refreshKill', steps: ctx.steps, killAt: Date.now() })
        ctx.ui.say('closing')
        await ctx.native.Device.kill({ delayMs: 500 })
        return { status: 'continues' }
      }

      if (!(await bornAfter(ctx, flow.killAt))) return idle('the app was not closed in between')
      ctx.step('killed')
      const elapsedS = (Date.now() - flow.killAt) / 1000
      const again = await request(ctx, '/spike/auth/refresh', { method: 'POST', body: { refresh_token: token } })
      if (again.status === 200 && again.data.grace !== true) {
        await store.set(again.data.refresh_token)
        return idle('the cut refresh had not reached the server: nothing was tested, run it again')
      }
      ctx.step('old-token-reused')
      if (again.status === 200) await store.set(again.data.refresh_token)
      else await store.remove()
      return refreshKillVerdict({ recovered: again.status === 200, elapsedS, graceS })
    },
  },
  {
    id: 'payReturn', manual: true, timeoutMs: 150000, requires: ['opened', 'returned', 'browser-finished'],
    async run(ctx) {
      if (!ctx.native.available()) return blocked(NOT_IN_APP)
      if (!ctx.server) return blocked(NO_SERVER)
      const uuid = crypto.randomUUID()
      let finished = false
      const finishHandle = await ctx.native.Browser.addListener('browserFinished', () => {
        finished = true
      })
      try {
        const returning = once(ctx.native.App, 'appUrlOpen', 120000)
        const started = performance.now()
        await ctx.native.Browser.open({ url: `${ctx.server}/spike/pay/${uuid}` })
        ctx.step('opened')
        const event = await returning
        if (!event) return idle('the app was not opened by the payment page link')
        if (parsePayLink(event.url, ctx.build.payScheme || 'rizqim') !== uuid) return fail(`came back with an unexpected link: ${String(event.url).slice(0, 80)}`)
        ctx.step('returned')
        const took = ms(started)
        let how = 'by itself'
        for (let waited = 0; !finished && waited < 3000; waited += 100) await sleep(100)
        if (!finished) {
          how = 'only after Browser.close()'
          await ctx.native.Browser.close()
          for (let waited = 0; !finished && waited < 3000; waited += 100) await sleep(100)
        }
        const via = (await request(ctx, `/spike/pay/${uuid}/stats`)).data?.via || []
        const path = via.includes('tap') ? 'the button was tapped' : via.includes('auto') ? 'the page redirected by itself' : 'unknown'
        if (!finished) return fail(`returned (${path}) but browserFinished never came`, took, 'ms')
        ctx.step('browser-finished')
        return { status: 'pass', value: took, unit: 'ms', detail: `${path}; browserFinished ${how}; page ${document.visibilityState}` }
      } finally {
        await finishHandle?.remove?.()
      }
    },
  },
  {
    id: 'push', manual: true, timeoutMs: 180000, requires: ['token', 'sent-by-server', 'killed', 'opened-by-tap', 'data-matches'],
    async run(ctx) {
      if (!ctx.native.available()) return blocked(NOT_IN_APP)
      if (!ctx.build.firebase) return blocked('built without google-services.json (no Firebase test project yet)')
      if (!ctx.server) return blocked(NO_SERVER)
      const flow = ctx.flow.get()
      const Push = ctx.native.Push

      if (flow?.id !== 'push') {
        const health = (await request(ctx, '/spike/health')).data
        if (!health?.push) return blocked('the fixture server has no Firebase key (SPIKE_FCM_SERVICE_ACCOUNT)')
        await Push.createChannel({ id: CHANNEL, name: 'Buyurtmalar', importance: 4 })
        const permission = await Push.requestPermissions()
        if (permission.receive !== 'granted') return idle(`notification permission: ${permission.receive}`)
        const started = performance.now()
        const failed = once(Push, 'registrationError', 30000)
        const registered = once(Push, 'registration', 30000)
        await Push.register()
        const result = await Promise.race([registered.then((token) => ({ token })), failed.then((error) => (error ? { error } : new Promise(() => {})))])
        if (!result?.token?.value) return fail(`no token: ${JSON.stringify(result?.error || 'timeout').slice(0, 120)}`)
        ctx.step('token')
        const tokenMs = ms(started)
        const order = crypto.randomUUID()
        const asked = await request(ctx, '/spike/push', { method: 'POST', body: { token: result.token.value, order_uuid: order, delay_s: 6 } })
        if (asked.status !== 202) return fail(`the server refused to send (${asked.status} ${asked.data?.reason || ''})`)
        ctx.flow.set({ id: 'push', steps: ctx.steps, killAt: Date.now(), order, tokenMs })
        ctx.ui.say('closingPush')
        await ctx.native.Device.kill({ delayMs: 2500 })
        return { status: 'continues' }
      }

      // A tap on the notification that started the app is kept for the first listener, so it arrives at once.
      // Later than a few seconds means the app was opened another way: that is not the closed-app case.
      const action = await once(Push, 'pushNotificationActionPerformed', 6000, (event) => event?.notification?.data?.order_uuid !== undefined)
      const state = (await request(ctx, `/spike/push/status?order_uuid=${flow.order}`)).data
      if (state?.state === 'failed') return fail(`FCM refused the message: ${state.error}`)
      if (state?.state !== 'sent') return idle(`the server has not sent the message (${state?.state})`)
      ctx.step('sent-by-server')
      if (!(await bornAfter(ctx, flow.killAt))) return idle('the app was not closed in between')
      ctx.step('killed')
      if (!action) return idle('the app was not opened by a tap on the notification')
      ctx.step('opened-by-tap')
      if (action.notification.data.order_uuid !== flow.order) return fail('the notification carried another order id')
      ctx.step('data-matches')
      return { status: 'pass', value: Math.round((Date.now() - flow.killAt) / 100) / 10, unit: 's', detail: `token in ${flow.tokenMs} ms; closed app, system notification, tap opened the app with data.order_uuid` }
    },
  },
  {
    id: 'keyboard', manual: true, timeoutMs: 40000, requires: ['focused', 'keyboard-shown', 'measured'],
    async run(ctx) {
      if (!ctx.native.available()) return blocked(NOT_IN_APP)
      const { field, button, close } = ctx.ui.keyboardStage()
      try {
        const viewportBefore = window.innerHeight
        let keyboardHeight = 0
        const shown = once(ctx.native.Keyboard, 'keyboardDidShow', 30000).then((event) => {
          keyboardHeight = event?.keyboardHeight || 0
          return event
        })
        field.focus()
        ctx.step('focused')
        if (!(await shown)) return idle('the keyboard did not open: tap the field')
        ctx.step('keyboard-shown')
        await sleep(900) // the resize settles
        field.scrollIntoView({ block: 'nearest' })
        await frames(2)
        const visual = window.visualViewport
        const fieldBox = field.getBoundingClientRect()
        const measured = {
          keyboardHeight,
          viewportBefore,
          viewportAfter: window.innerHeight,
          visibleBottom: visual.offsetTop + visual.height,
          buttonBottom: button.getBoundingClientRect().bottom,
          fieldTop: fieldBox.top,
          fieldBottom: fieldBox.bottom,
        }
        ctx.step('measured')
        return keyboardVerdict(measured)
      } finally {
        field.blur()
        close()
      }
    },
  },
  {
    id: 'back', manual: true, timeoutMs: 40000, requires: ['event', 'stayed-open'],
    async run(ctx) {
      if (!ctx.native.available()) return blocked(NOT_IN_APP)
      const device = await ctx.device()
      const event = await once(ctx.native.App, 'backButton', 30000)
      if (!event) return idle('no back press arrived')
      ctx.step('event')
      await sleep(600)
      if (document.visibilityState !== 'visible') return fail('the back press reached the page but the app went away')
      ctx.step('stayed-open')
      const mode = { 0: 'three buttons', 1: 'two buttons', 2: 'gestures' }[device.navigationMode] || 'unknown navigation'
      return { status: 'pass', value: 1, unit: 'x', detail: `backButton event, ${mode}, Android ${device.release}, target API ${device.targetSdk}` }
    },
  },
  {
    id: 'edgeBack', manual: true, timeoutMs: 40000, requires: ['start-seen', 'commit-seen'],
    async run(ctx) {
      if (!ctx.native.available()) return blocked(NOT_IN_APP)
      const device = await ctx.device()
      if (device.sdkInt < 34) return blocked(`predictive back needs Android 14; this phone has Android ${device.release}`)
      if (device.navigationMode !== 2) return blocked('the phone uses navigation buttons, not gestures')
      const seen = { start: 0, progress: 0, commit: 0, cancel: 0, edge: null }
      const handle = await ctx.native.App.addListener('edgeGesture', (event) => {
        if (event.phase in seen) seen[event.phase] += 1
        if (event.swipeEdge) seen.edge = event.swipeEdge
      })
      try {
        await ctx.native.App.toggleEdgeGestureHandler({ enabled: true })
        for (let waited = 0; seen.commit === 0 && waited < 30000; waited += 100) await sleep(100)
        if (seen.start > 0) ctx.step('start-seen')
        if (seen.commit === 0) return idle('no edge swipe was completed')
        ctx.step('commit-seen')
        if (seen.start === 0) return fail('the gesture was committed without a start event')
        return { status: 'pass', value: seen.progress, unit: 'events', detail: `edge ${seen.edge}, ${seen.progress} progress events before the commit, ${seen.cancel} cancelled` }
      } finally {
        await ctx.native.App.toggleEdgeGestureHandler({ enabled: false })
        await handle?.remove?.()
      }
    },
  },
  {
    id: 'stripDrag', manual: true, timeoutMs: 50000, requires: ['three-gestures'],
    async run(ctx) {
      if (!ctx.native.available()) return blocked(NOT_IN_APP)
      const device = await ctx.device()
      if (device.navigationMode !== 2) return blocked('the phone uses navigation buttons: there is no edge gesture to collide with')
      const { strip, close } = ctx.ui.stripStage()
      let pageDrags = 0
      let systemBacks = 0
      let downAt = null
      const down = (event) => {
        downAt = event.clientX <= 24 ? event.clientX : null
      }
      const move = (event) => {
        if (downAt !== null && event.clientX - downAt > 40) {
          pageDrags += 1
          downAt = null
        }
      }
      strip.addEventListener('pointerdown', down)
      strip.addEventListener('pointermove', move)
      const handle = await ctx.native.App.addListener('backButton', () => {
        systemBacks += 1
      })
      try {
        for (let waited = 0; pageDrags + systemBacks < 3 && waited < 40000; waited += 100) await sleep(100)
        if (pageDrags + systemBacks < 3) return idle(`${pageDrags + systemBacks} of 3 swipes from the left edge`)
        ctx.step('three-gestures')
        const zone = Math.round((device.gestures?.left || 0) / device.density)
        const detail = `${pageDrags} swipes moved the row, ${systemBacks} were taken by the system as "back"; the system's edge zone is ${zone} dp`
        return systemBacks === 0 ? { status: 'pass', value: 0, unit: 'x', detail } : fail(detail, systemBacks, 'x')
      } finally {
        await handle?.remove?.()
        close()
      }
    },
  },
  {
    id: 'geolocation', manual: true, timeoutMs: 60000, requires: ['asked', 'position'],
    async run(ctx) {
      if (!ctx.native.available()) return blocked(NOT_IN_APP)
      const started = performance.now()
      ctx.step('asked')
      const position = await new Promise((resolve) => {
        navigator.geolocation.getCurrentPosition(resolve, (error) => resolve({ error }), { enableHighAccuracy: true, timeout: 45000, maximumAge: 0 })
      })
      if (position.error) {
        const why = { 1: 'permission denied (or the shell did not ask)', 2: 'position unavailable (is location switched on?)', 3: 'no position in 45 s' }[position.error.code] || 'unknown error'
        return position.error.code === 1 ? fail(why) : idle(why)
      }
      if (!Number.isFinite(position.coords?.accuracy)) return fail('a position without accuracy')
      ctx.step('position')
      return { status: 'pass', value: Math.round(position.coords.accuracy), unit: 'm', detail: `navigator.geolocation answered in ${ms(started)} ms, no plugin` }
    },
  },
  {
    id: 'fontScale', manual: true, requires: ['system-scale', 'text-measured'],
    async run(ctx) {
      if (!ctx.native.available()) return blocked(NOT_IN_APP)
      const device = await ctx.device()
      if (!Number.isFinite(device.fontScale)) return fail('the system font scale is unknown')
      ctx.step('system-scale')
      const ratio = textRatio()
      ctx.step('text-measured')
      return fontVerdict(device.fontScale, ratio)
    },
  },
  {
    id: 'warmStart', manual: true, timeoutMs: 120000, requires: ['backgrounded', 'resumed'],
    async run(ctx) {
      if (!ctx.native.available()) return blocked(NOT_IN_APP)
      const samples = []
      let away = false
      const handle = await ctx.native.App.addListener('appStateChange', async ({ isActive }) => {
        if (!isActive) {
          away = true
          ctx.step('backgrounded')
          return
        }
        if (!away) return
        away = false
        const started = performance.now()
        const painted = await frames(2)
        samples.push(Math.round(painted - started))
        ctx.step('resumed')
        ctx.ui.say('warmProgress', { n: samples.length })
      })
      try {
        for (let waited = 0; samples.length < 3 && waited < 110000; waited += 200) await sleep(200)
        if (samples.length < 3) return idle(`${samples.length} of 3 returns measured`)
        const value = median(samples)
        const cls = deviceClass(await ctx.device())
        const judged = band('warmStartMs', value, cls)
        return { status: judged.status, value, unit: 'ms', detail: `resume → second painted frame of this page, 3 returns (${samples.join(', ')}); limit ${judged.limit} ms`, extra: { samples } }
      } finally {
        await handle?.remove?.()
      }
    },
  },
]

export const AUTOMATIC = PROBES.filter((probe) => !probe.manual).map((probe) => probe.id)

// The run inside the Mini App (spike-boot.js, mode "perf") → five results
export function perfResults(run, cls) {
  const steps = ['run']
  const results = {}
  const notes = [...(run.notes || []), ...(run.errors || []).map((error) => `page error: ${error}`)]
  const overflow = (run.overflow || []).filter((entry) => entry.px > 0).map((entry) => `${entry.path} overflows by ${entry.px} px`)
  if (run.articles > 0 && Number.isFinite(run.homeMs)) {
    steps.push('home-rendered')
    results.catalog = { status: (run.errors || []).length ? 'fail' : 'pass', value: run.homeMs, unit: 'ms', detail: [`${run.articles} dish cards from the fixture API, page load to usable home`, ...notes, ...overflow].join('; ') }
  } else {
    results.catalog = { status: 'fail', detail: ['the home page did not render', ...notes].join('; ') }
  }
  const verdicts = perfVerdicts(run, cls)
  results.tap = verdicts.tap
  results.transition = verdicts.transition
  results.scroll = verdicts.scroll
  results.longFrame = verdicts.longFrame
  return { steps, results }
}

export const PERF_DEFS = {
  catalog: { id: 'catalog', requires: ['run', 'home-rendered'] },
  tap: { id: 'tap', requires: ['run'] },
  transition: { id: 'transition', requires: ['run'] },
  scroll: { id: 'scroll', requires: ['run'] },
  longFrame: { id: 'longFrame', requires: ['run'] },
  coldStart: { id: 'coldStart', requires: ['launches'] },
}

// spike.cold (written by spike-boot.js, mode "cold") → the cold start result. The first launch is the warm-up.
export function coldResult(state, cls) {
  const launches = (state?.launches || []).slice(1)
  const samples = launches.map((launch) => launch.ms).filter(Number.isFinite)
  const missed = launches.length - samples.length
  if (launches.length >= COLD_SAMPLES && samples.length < COLD_SAMPLES) {
    return { steps: ['launches'], result: { status: 'fail', detail: `${missed} of ${launches.length} launches never reached a usable home page in 30 s` } }
  }
  return { steps: samples.length >= COLD_SAMPLES ? ['launches'] : [], result: coldStartVerdict(samples, cls) }
}
