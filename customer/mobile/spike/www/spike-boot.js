// Put into the Mini App's index.html in the place of Telegram's script (scripts/prepare-web.mjs). The Mini App's own
// code is untouched; this file decides what the launch is for, by localStorage "spike.mode":
//   page (default)  go to the test page
//   browse          open the Mini App as a fake Telegram account, with a button back to the test page
//   perf            the same, then scroll, tap and change pages by itself, measure, and go back
//   cold            the same, record the time from process start to a usable home page, end the process
(function () {
  'use strict'
  var MODE = 'spike.mode'
  var mode = localStorage.getItem(MODE) || 'page'
  var back = function () {
    localStorage.setItem(MODE, 'page')
    location.replace('/spike/index.html')
  }
  if (mode !== 'browse' && mode !== 'perf' && mode !== 'cold') {
    back()
    return
  }

  // What Telegram hands the Mini App on launch; the bundled SDK reads it from sessionStorage (customer/miniapp/e2e/fixtures.ts).
  // The fixture server is the only one that would verify the hash, and it does not.
  var user = { id: 555000111, first_name: 'Ali', username: 'user_555000111', language_code: 'uz' }
  var initData = 'query_id=SPIKE&user=' + encodeURIComponent(JSON.stringify(user)) + '&auth_date=' + Math.floor(Date.now() / 1000) + '&hash=spike'
  sessionStorage.setItem('__telegram__initParams', JSON.stringify({ tgWebAppData: initData, tgWebAppVersion: '8.0', tgWebAppPlatform: 'android' }))

  var errors = []
  window.addEventListener('error', function (event) { errors.push(String(event.message).slice(0, 200)) })
  window.addEventListener('unhandledrejection', function (event) { errors.push(String(event.reason && event.reason.message || event.reason).slice(0, 200)) })

  var frame = function () { return new Promise(function (resolve) { requestAnimationFrame(resolve) }) }
  var sleep = function (ms) { return new Promise(function (resolve) { setTimeout(resolve, ms) }) }
  // The bridge's own entry point: this page has no Capacitor JavaScript of its own
  var native = function () {
    var cap = window.Capacitor
    if (!cap || typeof cap.nativePromise !== 'function') return null
    return {
      sinceProcessStart: function () { return cap.nativePromise('SpikeDevice', 'sinceProcessStart') },
      kill: function (options) { return cap.nativePromise('SpikeDevice', 'kill', options) },
    }
  }

  var banner = document.createElement('div')
  banner.setAttribute('data-spike', 'banner')
  banner.style.cssText = 'position:fixed;z-index:2147483647;right:8px;top:calc(env(safe-area-inset-top, 0px) + 8px);padding:8px 12px;border-radius:999px;background:#111;color:#fff;font:600 13px system-ui,sans-serif;opacity:.88'
  var say = function (text) { banner.textContent = text }
  var mount = function () { (document.body || document.documentElement).appendChild(banner) }
  if (document.body) mount()
  else document.addEventListener('DOMContentLoaded', mount)

  // The home page is usable: dish cards from the API and the bottom navigation are on the screen
  var homeReady = function () { return document.querySelector('#root article') && document.querySelector('#root nav a') }
  var waitFor = function (check, timeoutMs) {
    var started = performance.now()
    return new Promise(function (resolve) {
      var tick = function () {
        if (check()) return resolve(true)
        if (performance.now() - started > timeoutMs) return resolve(false)
        requestAnimationFrame(tick)
      }
      tick()
    })
  }

  // Resolves with the time of the first frame after the DOM under #root stopped changing for `quietMs`
  var settled = function (quietMs, timeoutMs) {
    return new Promise(function (resolve) {
      var root = document.getElementById('root')
      var first = null
      var last = null
      var started = performance.now()
      var observer = new MutationObserver(function () {
        requestAnimationFrame(function (time) {
          if (first === null) first = time
          last = time
        })
      })
      observer.observe(root, { childList: true, subtree: true, attributes: true, characterData: true })
      var poll = function () {
        var now = performance.now()
        if ((last !== null && now - last > quietMs) || now - started > timeoutMs) {
          observer.disconnect()
          return resolve({ first: first, last: last })
        }
        setTimeout(poll, 30)
      }
      poll()
    })
  }

  var scroller = function () {
    var best = document.scrollingElement
    var range = best.scrollHeight - best.clientHeight
    document.querySelectorAll('#root *').forEach(function (element) {
      var extra = element.scrollHeight - element.clientHeight
      if (extra > range && /auto|scroll/.test(getComputedStyle(element).overflowY)) {
        best = element
        range = extra
      }
    })
    return best
  }

  var scrollRun = async function (seconds) {
    var target = scroller()
    var frames = []
    var direction = 1
    var started = await frame()
    var previous = started
    while (previous - started < seconds * 1000) {
      var time = await frame()
      var delta = time - previous
      previous = time
      frames.push(Math.round(delta * 10) / 10)
      var max = target.scrollHeight - target.clientHeight
      if (max <= 0) break
      var next = target.scrollTop + direction * 1.2 * Math.min(delta, 50) // 1200 px/s, like a firm swipe
      if (next >= max) direction = -1
      if (next <= 0) direction = 1
      target.scrollTop = Math.max(0, Math.min(max, next))
    }
    return { frames: frames, seconds: (previous - started) / 1000, range: target.scrollHeight - target.clientHeight }
  }

  var perfRun = async function () {
    var run = { at: new Date().toISOString(), taps: [], transitions: [], frames: [], scrollSeconds: 0, overflow: [], errors: errors, notes: [] }
    try {
      say('O\u2018lchanmoqda\u2026 tegmang')
      var ready = await waitFor(homeReady, 30000)
      run.homeMs = Math.round(performance.now())
      run.articles = document.querySelectorAll('#root article').length
      if (!ready) {
        run.notes.push('home page did not render in 30 s')
        return run
      }
      await sleep(2000) // pictures and the late requests of the home page

      var scrolled = await scrollRun(10)
      run.frames = scrolled.frames
      run.scrollSeconds = Math.round(scrolled.seconds * 10) / 10
      run.scrollRangePx = scrolled.range
      scroller().scrollTop = 0
      await sleep(300)

      // Taps: the last button of five dish cards (adds the dish to the cart); click → first frame that shows a change.
      // The cards are looked up again for every tap: the list is drawn anew when the cart changes.
      var dishButton = function (index) {
        var cards = Array.prototype.slice.call(document.querySelectorAll('#root article')).filter(function (card) { return card.querySelector('img') })
        var all = cards[index] ? cards[index].querySelectorAll('button') : []
        return all.length ? all[all.length - 1] : null
      }
      for (var i = 0; i < 5; i += 1) {
        var button = dishButton(i)
        if (!button) {
          run.notes.push('no button on dish card ' + i)
          continue
        }
        button.scrollIntoView({ block: 'center' })
        await sleep(300)
        var wait = settled(250, 3000)
        var clicked = performance.now()
        button.click()
        var change = await wait
        if (change.first !== null) run.taps.push(Math.round(change.first - clicked))
        else run.notes.push('tap ' + i + ' changed nothing')
        var dialog = document.querySelector('[role="dialog"]')
        if (dialog) {
          run.notes.push('a sheet opened on tap ' + i)
          // Escape closes the Mini App's sheets; history.back() here would leave the Mini App
          document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }))
          await sleep(400)
          if (document.querySelector('[role="dialog"]')) run.notes.push('the sheet stayed open')
        }
      }

      // Page changes through the bottom navigation: one round to load the chunks and the data, one measured
      var tabs = function () { return Array.prototype.slice.call(document.querySelectorAll('#root nav a')) }
      var order = [1, 2, 3, 0]
      for (var round = 0; round < 2; round += 1) {
        for (var j = 0; j < order.length; j += 1) {
          var link = tabs()[order[j]]
          if (!link) continue
          var before = location.pathname
          var done = settled(250, 5000)
          var at = performance.now()
          link.click()
          var result = await done
          if (round === 1 && location.pathname !== before && result.last !== null) run.transitions.push(Math.round(result.last - at))
          run.overflow.push({ path: location.pathname, px: Math.max(0, document.documentElement.scrollWidth - window.innerWidth) })
        }
      }
    } catch (error) {
      run.notes.push('run failed: ' + String(error && error.message || error).slice(0, 200))
    }
    return run
  }

  var COLD_LAUNCHES = 6 // the first is a warm-up (it signs in), five are measured

  var coldSample = async function () {
    var ready = await waitFor(homeReady, 30000)
    var ms = null
    try {
      ms = ready && native() ? Math.round((await native().sinceProcessStart()).ms) : null
    } catch (error) {
      errors.push('sinceProcessStart: ' + String(error && error.message || error))
    }
    var state = JSON.parse(localStorage.getItem('spike.cold') || '{"launches":[]}')
    state.launches.push({ ms: ms, at: Date.now(), webMs: Math.round(performance.now()) })
    localStorage.setItem('spike.cold', JSON.stringify(state))
    if (state.launches.length >= COLD_LAUNCHES || !native()) return back()
    say(state.launches.length + ' / ' + COLD_LAUNCHES + ' \u2014 ilova yopiladi, belgisini qayta bosing')
    await sleep(1500)
    native().kill({ delayMs: 0 })
  }

  window.__spike = { mode: mode, homeReady: homeReady }

  if (mode === 'browse') {
    banner.style.opacity = '1'
    say('\u2190 Sinov')
    banner.addEventListener('click', back)
    return
  }
  if (mode === 'cold') {
    say('O\u2018lchanmoqda\u2026')
    coldSample()
    return
  }
  // A run that hangs still comes back
  var watchdog = setTimeout(function () {
    localStorage.setItem('spike.perf', JSON.stringify({ at: new Date().toISOString(), taps: [], transitions: [], frames: [], scrollSeconds: 0, errors: errors, notes: ['the run did not finish in 120 s'] }))
    back()
  }, 120000)
  perfRun().then(function (run) {
    clearTimeout(watchdog)
    localStorage.setItem('spike.perf', JSON.stringify(run))
    back()
  })
})()
