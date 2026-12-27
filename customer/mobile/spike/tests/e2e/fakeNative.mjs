// The native half of the Capacitor bridge, played by the test. The page runs Capacitor's real JavaScript
// (native-bridge.js as the WebView would inject it, then @capacitor/core); only what Java would answer is scripted here.
import { readFileSync } from 'node:fs'
import { dirname, extname, join, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'

const here = dirname(fileURLToPath(import.meta.url))
export const spikeRoot = resolve(here, '../..')
export const webRoot = join(spikeRoot, 'web')
export const APP_ORIGIN = 'https://localhost'
const bridgeSource = readFileSync(join(spikeRoot, 'node_modules/@capacitor/android/capacitor/src/main/assets/native-bridge.js'), 'utf8')

const TYPES = { '.html': 'text/html; charset=utf-8', '.js': 'text/javascript', '.css': 'text/css', '.json': 'application/json', '.svg': 'image/svg+xml', '.png': 'image/png', '.woff2': 'font/woff2' }

// https://localhost served from web/ the way Capacitor's local server does: a path without a file falls back to index.html
export async function serveApp(page, overrides = {}) {
  await page.route(`${APP_ORIGIN}/**`, async (route) => {
    const path = decodeURIComponent(new URL(route.request().url()).pathname)
    if (overrides[path] !== undefined) return route.fulfill({ status: 200, contentType: TYPES[extname(path)] || 'text/plain', body: overrides[path] })
    const file = extname(path) ? join(webRoot, path) : join(webRoot, 'index.html')
    try {
      return await route.fulfill({ status: 200, contentType: TYPES[extname(file)] || 'application/octet-stream', body: readFileSync(file) })
    } catch {
      return route.fulfill({ status: 404, body: 'not found' })
    }
  })
}

const promise = (...names) => names.map((name) => ({ name, rtype: 'promise' }))
const listeners = [{ name: 'addListener' }, { name: 'removeListener' }, { name: 'removeAllListeners', rtype: 'promise' }]
const HEADERS = [
  { name: 'App', methods: [...listeners, ...promise('toggleEdgeGestureHandler', 'getInfo', 'minimizeApp')] },
  { name: 'Browser', methods: [...listeners, ...promise('open', 'close')] },
  { name: 'Keyboard', methods: [...listeners, ...promise('show', 'hide')] },
  { name: 'PushNotifications', methods: [...listeners, ...promise('createChannel', 'requestPermissions', 'register')] },
  { name: 'Share', methods: promise('share') },
  { name: 'SecureStorage', methods: promise('internalSetItem', 'internalGetItem', 'internalRemoveItem') },
  { name: 'SpikeDevice', methods: promise('info', 'sinceProcessStart', 'memory', 'kill') },
]

export class FakeNative {
  storage = new Map() // the Keystore: survives a "kill"
  calls = []
  processStartedAt = Date.now() - 4000
  killed = 0
  shared = null
  browser = { opened: [], closed: 0, finishOnClose: true }
  push = { permission: 'granted', token: 'fake-fcm-token-'.padEnd(60, 'x') }
  device = {
    sdkInt: 35, release: '15', manufacturer: 'Test', model: 'Phone 1', targetSdk: 36, totalRamMb: 1870, lowRam: false, cores: 4,
    webViewPackage: 'com.google.android.webview', webViewVersion: '141.0.7390.122', density: 2, fontScale: 1, navigationMode: 2,
    windowWidthPx: 780, windowHeightPx: 1688, webViewLeftPx: 0, webViewTopPx: 0, webViewWidthPx: 780, webViewHeightPx: 1688,
    systemBars: { top: 0, right: 0, bottom: 0, left: 0 }, cutout: { top: 0, right: 0, bottom: 0, left: 0 },
    gestures: { top: 0, right: 48, bottom: 64, left: 48 }, ime: { top: 0, right: 0, bottom: 0, left: 0 },
  }
  #listeners = new Map() // "Plugin:event" → Set of callback ids
  #retained = new Map()
  #page

  async install(page) {
    this.#page = page
    await page.exposeBinding('__nativeCall', (_source, json) => this.#handle(JSON.parse(json)))
    await page.addInitScript({
      content: `window.androidBridge = { postMessage: function (json) { window.__nativeCall(json) } };
window.Capacitor = { PluginHeaders: ${JSON.stringify(HEADERS)} };
${bridgeSource}`,
    })
    // A new page is a new WebView: its listeners are gone
    page.on('framenavigated', (frame) => frame === page.mainFrame() && this.#listeners.clear())
  }

  /** The app is opened again: a new process. */
  async reopen(path = '/') {
    this.processStartedAt = Date.now()
    await this.#page.goto(APP_ORIGIN + path)
  }

  /** Native → page event. retain: kept for the first listener, like notifyListeners(event, data, true). */
  async emit(plugin, event, data = {}, { retain = false } = {}) {
    const key = `${plugin}:${event}`
    const ids = [...(this.#listeners.get(key) || [])]
    if (ids.length === 0) {
      if (retain) this.#retained.set(key, [...(this.#retained.get(key) || []), data])
      return 0
    }
    for (const callbackId of ids) await this.#answer({ callbackId, pluginId: plugin, methodName: 'addListener' }, data, true)
    return ids.length
  }

  hasListener(plugin, event) {
    return (this.#listeners.get(`${plugin}:${event}`)?.size || 0) > 0
  }

  #answer(call, data, save = false) {
    return this.#page.evaluate((result) => window.Capacitor.fromNative(result), { callbackId: call.callbackId, pluginId: call.pluginId, methodName: call.methodName, success: true, data, save }).catch(() => {})
  }

  #reject(call, message) {
    return this.#page.evaluate((result) => window.Capacitor.fromNative(result), { callbackId: call.callbackId, pluginId: call.pluginId, methodName: call.methodName, success: false, error: { message } }).catch(() => {})
  }

  async #handle(call) {
    if (call.type || call.pluginId === 'Console') return
    const { pluginId: plugin, methodName: method, options } = call
    this.calls.push({ plugin, method, options })
    const key = `${plugin}:${options?.eventName}`
    if (method === 'addListener') {
      if (!this.#listeners.has(key)) this.#listeners.set(key, new Set())
      this.#listeners.get(key).add(call.callbackId)
      for (const data of this.#retained.get(key) || []) await this.#answer(call, data, true)
      this.#retained.delete(key)
      return
    }
    if (method === 'removeListener') return void this.#listeners.get(key)?.delete(options.callbackId)

    const answer = this.#methods()[`${plugin}.${method}`]
    if (!answer) return this.#reject(call, `${plugin}.${method} is not scripted`)
    try {
      return this.#answer(call, await answer(options || {}))
    } catch (error) {
      return this.#reject(call, error.message)
    }
  }

  #methods() {
    return {
      'SpikeDevice.info': () => ({ ...this.device, sinceProcessStartMs: Date.now() - this.processStartedAt }),
      'SpikeDevice.sinceProcessStart': () => ({ ms: Date.now() - this.processStartedAt }),
      'SpikeDevice.memory': () => ({ appProcessPssKb: 90000 }),
      'SpikeDevice.kill': () => {
        this.killed += 1
        return {}
      },
      'SecureStorage.internalSetItem': ({ prefixedKey, data }) => void this.storage.set(prefixedKey, data),
      'SecureStorage.internalGetItem': ({ prefixedKey }) => ({ data: this.storage.get(prefixedKey) ?? null }),
      'SecureStorage.internalRemoveItem': ({ prefixedKey }) => ({ success: this.storage.delete(prefixedKey) }),
      'App.toggleEdgeGestureHandler': () => ({}),
      'Browser.open': ({ url }) => void this.browser.opened.push(url),
      'Browser.close': async () => {
        this.browser.closed += 1
        if (this.browser.finishOnClose) setTimeout(() => this.emit('Browser', 'browserFinished'), 50)
      },
      'PushNotifications.createChannel': () => ({}),
      'PushNotifications.requestPermissions': () => ({ receive: this.push.permission }),
      'PushNotifications.register': () => {
        setTimeout(() => this.emit('PushNotifications', 'registration', { value: this.push.token }), 50)
      },
      'Share.share': (options) => {
        this.shared = options
        return { activityType: 'test' }
      },
    }
  }
}
