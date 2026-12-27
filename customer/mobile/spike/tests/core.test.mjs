// The rules every verdict of the test page goes through (www/spike/core.js): no green without evidence, the numeric
// fail line of the speed gate, and the small parsers.
import assert from 'node:assert/strict'
import { test } from 'node:test'
import {
  FAIL_FACTOR, HYPOTHESES, LIMITS, band, coldStartVerdict, deviceClass, fontVerdict, frameStats, gate, hypothesisTable,
  insetsVerdict, keyboardVerdict, median, parsePayLink, perfVerdicts, refreshKillVerdict, reportText, seal, webViewMajor,
} from '../www/spike/core.js'

const def = { id: 'cors', requires: ['preflight', 'answer'], manual: false }

test('a probe is never green without a number and without every step it declares', () => {
  assert.equal(seal(def, { status: 'pass', value: 120, unit: 'ms' }, ['preflight', 'answer']).status, 'pass')

  const noStep = seal(def, { status: 'pass', value: 120, unit: 'ms' }, ['preflight'])
  assert.equal(noStep.status, 'fail')
  assert.match(noStep.detail, /answer/)

  for (const value of [undefined, null, NaN, Infinity, '120']) {
    assert.equal(seal(def, { status: 'pass', value, unit: 'ms' }, ['preflight', 'answer']).status, 'fail', String(value))
  }
  assert.equal(seal(def, { status: 'pass', value: 1 }, ['preflight', 'answer']).status, 'fail', 'no unit')
  assert.equal(seal(def, { status: 'warn', value: 1, unit: 'ms' }, []).status, 'fail', 'amber needs the evidence too')
  assert.equal(seal(def, undefined, ['preflight', 'answer']).status, 'fail', 'a probe that returns nothing')
  assert.equal(seal(def, { status: 'green', value: 1, unit: 'ms' }, ['preflight', 'answer']).status, 'fail', 'an unknown status')
})

test('blocked needs its reason, fail keeps its number, idle stays grey', () => {
  assert.equal(seal(def, { status: 'blocked', reason: 'no server' }, []).status, 'blocked')
  assert.equal(seal(def, { status: 'blocked' }, []).status, 'fail')
  const failed = seal(def, { status: 'fail', value: 9000, unit: 'ms', detail: 'slow' }, ['preflight'])
  assert.deepEqual([failed.status, failed.value, failed.unit], ['fail', 9000, 'ms'])
  assert.equal(seal(def, { status: 'idle', detail: 'not done' }, []).status, 'idle')
})

test('the fail line: green up to the limit, amber up to 1.5 times, red beyond', () => {
  assert.equal(FAIL_FACTOR, 1.5)
  assert.equal(band('coldStartMs', 4000, 'low').status, 'pass')
  assert.equal(band('coldStartMs', 4001, 'low').status, 'warn')
  assert.equal(band('coldStartMs', 6000, 'low').status, 'warn')
  assert.equal(band('coldStartMs', 6001, 'low').status, 'fail')
  assert.deepEqual(band('coldStartMs', 3000, 'mid'), { status: 'warn', limit: 2500, redLine: 3750 })
  assert.equal(band('tapMs', 100).status, 'pass')
  assert.equal(band('tapMs', 151).status, 'fail')
  assert.equal(band('transitionMs', 450).status, 'warn')
  assert.equal(band('warmStartMs', 1501).status, 'fail')
  assert.equal(band('longestFrameMs', 150).status, 'warn')
  // Higher is better: the red line is the limit divided by the factor
  assert.equal(band('scrollFps', 50).status, 'pass')
  assert.equal(band('scrollFps', 49.9).status, 'warn')
  assert.deepEqual(band('scrollFps', 33).status, 'fail')
  assert.ok(Math.abs(band('scrollFps', 40).redLine - 50 / 1.5) < 1e-9)
  assert.throws(() => band('nope', 1))
  assert.throws(() => band('tapMs', NaN))
  assert.equal(LIMITS.coldStartMs.low, 4000)
})

test('device class comes from memory', () => {
  assert.equal(deviceClass({ totalRamMb: 1870, lowRam: false }), 'low')
  assert.equal(deviceClass({ totalRamMb: 3700, lowRam: false }), 'mid')
  assert.equal(deviceClass({ totalRamMb: 3700, lowRam: true }), 'low')
  assert.equal(deviceClass(null), 'low', 'unknown is judged by the stricter-to-reach class? no: by the cheap phone limits')
})

test('median and frame statistics', () => {
  assert.equal(median([5, 1, 3]), 3)
  assert.equal(median([4, 1, 3, 2]), 2.5)
  assert.equal(median([]), null)
  const stats = frameStats([16.7, 16.7, 16.7, 33.4, 120, 16.7, 16.7])
  assert.equal(stats.longestMs, 120)
  assert.equal(stats.over100, 1)
  assert.ok(Math.abs(stats.medianFps - 1000 / 16.7) < 0.01)
  assert.equal(frameStats([]).medianFps, null)
})

test('speed verdicts need their samples', () => {
  const none = perfVerdicts({}, 'low')
  assert.ok(Object.values(none).every((verdict) => verdict.status === 'idle'))

  const run = perfVerdicts({ taps: [40, 60, 90, 300], transitions: [200, 250, 500], frames: Array(600).fill(16.7), scrollSeconds: 10 }, 'low')
  assert.equal(run.tap.status, 'warn') // p75 of the taps is 142.5
  assert.equal(run.tap.unit, 'ms')
  assert.equal(run.transition.status, 'pass') // median 250
  assert.equal(run.scroll.status, 'pass')
  assert.equal(run.longFrame.status, 'pass')

  const short = perfVerdicts({ taps: [40], transitions: [], frames: Array(20).fill(16.7), scrollSeconds: 0.3 }, 'low')
  assert.equal(short.tap.status, 'idle', 'one tap is not a measurement')
  assert.equal(short.scroll.status, 'idle', 'a third of a second of scrolling is not a measurement')
})

test('cold start: five samples after the warm-up, judged by the median', () => {
  assert.equal(coldStartVerdict([3000, 3100], 'low').status, 'idle')
  const good = coldStartVerdict([3900, 3000, 3100, 5000, 3200], 'low')
  assert.deepEqual([good.status, good.value, good.unit], ['pass', 3200, 'ms'])
  assert.equal(coldStartVerdict([3900, 3000, 3100, 5000, 3200], 'mid').status, 'warn')
  assert.equal(coldStartVerdict([7000, 7000, 7000, 7000, 7000], 'low').status, 'fail')
})

test('payment link: only rizqim://pay/<uuid>', () => {
  const uuid = '3f2b8c1e-9a4d-4e6f-8b7a-1c2d3e4f5a6b'
  assert.equal(parsePayLink(`rizqim://pay/${uuid}`), uuid)
  assert.equal(parsePayLink(`RIZQIM://pay/${uuid.toUpperCase()}`), uuid)
  for (const bad of [`rizqim://pay/${uuid}/x`, `rizqim://pay/${uuid}?a=1`, 'rizqim://pay/x', `https://pay/${uuid}`, `rizqim://order/${uuid}`, `rizqim://pay/${uuid.slice(1)}`, '', null, undefined, 42]) {
    assert.equal(parsePayLink(bad), null, String(bad))
  }
})

test('WebView version', () => {
  assert.equal(webViewMajor('119.0.6045.193'), 119)
  assert.equal(webViewMajor('Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Version/4.0 Chrome/111.0.5563.116 Mobile Safari/537.36'), 111)
  assert.equal(webViewMajor('nothing'), null)
})

test('insets: the page content must start exactly below the status bar', () => {
  const base = { density: 3, systemBars: { top: 96, bottom: 72 }, windowHeightPx: 2400 }
  // WebView 140+: the WebView is under the bars and env() carries the insets
  const passthrough = insetsVerdict({ ...base, webViewTopPx: 0, webViewHeightPx: 2400 }, { top: 32, bottom: 24 }, { top: 32, bottom: 24 })
  assert.deepEqual([passthrough.status, passthrough.value, passthrough.unit], ['pass', 0, 'dp'])
  // Older WebView: Capacitor pads the WebView, env() is 0
  const padded = insetsVerdict({ ...base, webViewTopPx: 96, webViewHeightPx: 2400 - 96 - 72 }, { top: 0, bottom: 0 }, { top: 0, bottom: 0 })
  assert.equal(padded.status, 'pass')
  // Under the bars but env() says 0: content hidden behind the status bar
  const hidden = insetsVerdict({ ...base, webViewTopPx: 0, webViewHeightPx: 2400 }, { top: 0, bottom: 0 }, { top: 32, bottom: 24 })
  assert.equal(hidden.status, 'fail')
  assert.equal(hidden.value, 32)
  assert.match(hidden.detail, /--safe-area-inset/)
  // Padded and env() too: a double gap
  assert.equal(insetsVerdict({ ...base, webViewTopPx: 96, webViewHeightPx: 2232 }, { top: 32, bottom: 24 }, { top: 0, bottom: 0 }).status, 'fail')
  assert.equal(insetsVerdict(null, { top: 0, bottom: 0 }, { top: 0, bottom: 0 }).status, 'idle')
})

test('font scale: only judged when the system font is enlarged', () => {
  assert.equal(fontVerdict(1, 1).status, 'idle')
  const follows = fontVerdict(1.3, 1.29)
  assert.deepEqual([follows.status, follows.value, follows.unit], ['pass', 1.29, 'x'])
  assert.equal(fontVerdict(1.3, 1.0).status, 'fail', 'the WebView ignores the setting')
  assert.equal(fontVerdict(2.0, 2.0).status, 'fail', 'beyond 130% a cap is needed')
  assert.equal(fontVerdict(1.3, NaN).status, 'fail')
})

test('keyboard: judged only when it was really open', () => {
  const closed = keyboardVerdict({ keyboardHeight: 0, viewportBefore: 800, viewportAfter: 800, visibleBottom: 800, buttonBottom: 790, fieldBottom: 700, fieldTop: 660 })
  assert.equal(closed.status, 'idle')
  const good = keyboardVerdict({ keyboardHeight: 300, viewportBefore: 800, viewportAfter: 500, visibleBottom: 500, buttonBottom: 492, fieldBottom: 430, fieldTop: 390 })
  assert.deepEqual([good.status, good.value, good.unit], ['pass', 300, 'px'])
  const covered = keyboardVerdict({ keyboardHeight: 300, viewportBefore: 800, viewportAfter: 800, visibleBottom: 500, buttonBottom: 790, fieldBottom: 700, fieldTop: 660 })
  assert.equal(covered.status, 'fail')
  // The keyboard opened and nothing was resized at all: it lies over the page, although the page still "sees" its button
  const overlaid = keyboardVerdict({ keyboardHeight: 300, viewportBefore: 800, viewportAfter: 800, visibleBottom: 800, buttonBottom: 790, fieldBottom: 700, fieldTop: 660 })
  assert.equal(overlaid.status, 'fail')
  assert.match(overlaid.detail, /over the page/)
  // Only the visual viewport shrank (WebView 139+): the fixed button stays under the keyboard
  const visualOnly = keyboardVerdict({ keyboardHeight: 300, viewportBefore: 800, viewportAfter: 800, visibleBottom: 500, buttonBottom: 790, fieldBottom: 480, fieldTop: 440 })
  assert.equal(visualOnly.status, 'fail')
})

test('a refresh cut by a kill: recovered or not, with the seconds it took to come back', () => {
  const ok = refreshKillVerdict({ recovered: true, elapsedS: 12, graceS: 30 })
  assert.deepEqual([ok.status, ok.value, ok.unit], ['pass', 12, 's'])
  const late = refreshKillVerdict({ recovered: false, elapsedS: 45, graceS: 30 })
  assert.equal(late.status, 'fail')
  assert.match(late.detail, /30/)
  assert.equal(refreshKillVerdict({ recovered: false, elapsedS: 5, graceS: 30 }).status, 'fail')
})

test('hypotheses table and the gate', () => {
  // The plan's table (3.10): E1–E18
  assert.deepEqual(Object.keys(HYPOTHESES), Array.from({ length: 18 }, (_, index) => `E${index + 1}`))
  assert.deepEqual(HYPOTHESES.E12, ['csp'])
  assert.deepEqual(HYPOTHESES.E13, ['cache304'])
  assert.deepEqual(HYPOTHESES.E14, ['realtime'])
  assert.deepEqual(HYPOTHESES.E15, ['refreshKill'])
  assert.deepEqual(HYPOTHESES.E16, ['edgeBack'])
  const all = Object.values(HYPOTHESES).flat()
  assert.equal(new Set(all).size, all.length, 'a probe belongs to one hypothesis')
  // E17 (the refresh token never reaches JavaScript) and E18 (WebView share in the server logs) cannot be shown by
  // a page: the app must never call them confirmed
  const inApp = (rows) => rows.filter((row) => row.id !== 'E17' && row.id !== 'E18')
  const outside = (rows) => rows.filter((row) => row.id === 'E17' || row.id === 'E18')

  const empty = hypothesisTable({})
  assert.ok(inApp(empty).every((row) => row.state === 'not-measured'))
  assert.ok(outside(empty).every((row) => row.state === 'outside-the-app'))

  const results = Object.fromEntries(all.map((id) => [id, { status: 'pass', value: 1, unit: 'ms' }]))
  assert.ok(inApp(hypothesisTable(results)).every((row) => row.state === 'confirmed'))
  assert.ok(outside(hypothesisTable(results)).every((row) => row.state === 'outside-the-app'))
  assert.equal(gate(results), 'green')

  // The plan's red line: E2, E3, E5 or E6 refuted is red whatever the speed is; not carried out is not green
  for (const id of ['E2', 'E3', 'E5', 'E6']) {
    const probe = HYPOTHESES[id][0]
    assert.equal(gate({ ...results, [probe]: { status: 'fail', detail: 'x' } }), 'red', id)
    assert.equal(gate({ ...results, [probe]: { status: 'idle' } }), 'incomplete', id)
    assert.equal(gate({ ...results, [probe]: { status: 'blocked', reason: 'x' } }), 'incomplete', id)
  }
  assert.equal(gate({ ...results, [HYPOTHESES.E4[0]]: { status: 'fail', detail: 'x' } }), 'green', 'push is not part of the line')

  results[HYPOTHESES.E4[0]] = { status: 'blocked', reason: 'no firebase' }
  assert.equal(hypothesisTable(results).find((row) => row.id === 'E4').state, 'blocked')

  results[HYPOTHESES.E8[0]] = { status: 'warn', value: 5000, unit: 'ms' }
  assert.equal(gate(results), 'amber')
  results[HYPOTHESES.E8[1]] = { status: 'fail', value: 400, unit: 'ms' }
  assert.equal(gate(results), 'red')
  assert.equal(hypothesisTable(results).find((row) => row.id === 'E8').state, 'refuted')

  delete results[HYPOTHESES.E8[1]]
  delete results[HYPOTHESES.E8[0]]
  assert.equal(gate(results), 'incomplete', 'a speed number that was not taken is not a pass')

  const text = reportText(results, { model: 'X1', totalRamMb: 2000 }, { commit: 'abcdef123456' })
  assert.match(text, /E4 .*BLOCKED/)
  assert.match(text, /X1/)
  assert.match(text, /abcdef12/)
})

test('runProbe: steps are recorded by the probe itself; errors and timeouts are never green', async () => {
  const { runProbe } = await import('../www/spike/core.js')
  const good = await runProbe({ id: 'x', requires: ['a'], run: async ({ step }) => { step('a'); return { status: 'pass', value: 3, unit: 'ms' } } }, {})
  assert.deepEqual([good.status, good.steps], ['pass', ['a']])

  const lazy = await runProbe({ id: 'x', requires: ['a'], run: async () => ({ status: 'pass', value: 3, unit: 'ms' }) }, {})
  assert.equal(lazy.status, 'fail')

  const thrown = await runProbe({ id: 'x', requires: [], run: async () => { throw new Error('boom') } }, {})
  assert.deepEqual([thrown.status, thrown.detail], ['fail', 'boom'])

  const never = () => new Promise(() => {})
  assert.equal((await runProbe({ id: 'x', requires: [], timeoutMs: 20, run: never }, {})).status, 'fail')
  assert.equal((await runProbe({ id: 'x', requires: [], timeoutMs: 20, manual: true, run: never }, {})).status, 'idle')

  const first = await runProbe({ id: 'x', requires: ['a', 'b'], run: async ({ step }) => { step('a'); return { status: 'continues' } } }, {})
  assert.deepEqual([first.status, first.steps], ['running', ['a']])
  const second = await runProbe({ id: 'x', requires: ['a', 'b'], run: async ({ step }) => { step('b'); return { status: 'pass', value: 1, unit: 's' } } }, {}, first.steps)
  assert.equal(second.status, 'pass')
})

test('every probe speaks for exactly one assumption, and every assumption has its probes', async () => {
  const { PROBES, PERF_DEFS, AUTOMATIC } = await import('../www/spike/probes.js')
  const ids = [...PROBES.map((probe) => probe.id), ...Object.keys(PERF_DEFS)].sort()
  assert.deepEqual(ids, Object.values(HYPOTHESES).flat().sort())
  for (const probe of [...PROBES, ...Object.values(PERF_DEFS)]) assert.ok(probe.requires.length > 0, `${probe.id} declares no step: it could be green without doing anything`)
  assert.deepEqual(AUTOMATIC, ['shell', 'csp', 'cors', 'cache304', 'realtime', 'keystore', 'insets', 'oldWebView'])
})

test('results of the run inside the Mini App', async () => {
  const { perfResults, coldResult, PERF_DEFS } = await import('../www/spike/probes.js')
  const empty = perfResults({ taps: [], transitions: [], frames: [], scrollSeconds: 0, notes: ['home page did not render in 30 s'] }, 'low')
  assert.equal(seal(PERF_DEFS.catalog, empty.results.catalog, empty.steps).status, 'fail')
  assert.equal(seal(PERF_DEFS.scroll, empty.results.scroll, empty.steps).status, 'idle')

  const run = { homeMs: 1800, articles: 50, taps: [30, 40, 50], transitions: [100, 120, 140], frames: Array(600).fill(16.7), scrollSeconds: 10, overflow: [{ path: '/cart', px: 12 }], errors: [], notes: [] }
  const full = perfResults(run, 'low')
  const catalog = seal(PERF_DEFS.catalog, full.results.catalog, full.steps)
  assert.deepEqual([catalog.status, catalog.value], ['pass', 1800])
  assert.match(catalog.detail, /\/cart overflows by 12 px/)
  assert.equal(seal(PERF_DEFS.tap, full.results.tap, full.steps).status, 'pass')
  assert.equal(seal(PERF_DEFS.tap, full.results.tap, []).status, 'fail', 'numbers without the run are refused')
  assert.equal(perfResults({ ...run, errors: ['boom'] }, 'low').results.catalog.status, 'fail', 'an uncaught error of the Mini App is a failure of E1')

  const launches = (values) => ({ launches: values.map((ms) => ({ ms })) })
  assert.equal(coldResult(launches([9000, 3000, 3100]), 'low').result.status, 'idle')
  const cold = coldResult(launches([9000, 3000, 3100, 3200, 3300, 3400]), 'low')
  assert.deepEqual([cold.result.status, cold.result.value, cold.steps], ['pass', 3200, ['launches']], 'the warm-up launch is dropped')
  assert.equal(coldResult(launches([9000, 3000, null, 3200, 3300, 3400]), 'low').result.status, 'fail')
  assert.equal(coldResult(null, 'low').result.status, 'idle')
})

test('words: the three languages have the same keys, every probe has a name, every step an instruction', async () => {
  const { STRINGS, pickLang, translate } = await import('../www/spike/i18n.js')
  const keys = Object.keys(STRINGS.uz).sort()
  assert.deepEqual(Object.keys(STRINGS.ru).sort(), keys)
  assert.deepEqual(Object.keys(STRINGS.en).sort(), keys)
  for (const probe of Object.values(HYPOTHESES).flat()) assert.ok(STRINGS.uz[`n_${probe}`], `no name for ${probe}`)
  const { MANUAL_STEPS } = await import('../www/spike/steps.js')
  for (const step of MANUAL_STEPS) assert.ok(STRINGS.uz[`h_${step.id}`], `no instruction for ${step.id}`)
  const covered = MANUAL_STEPS.flatMap((step) => step.probes)
  const { AUTOMATIC } = await import('../www/spike/probes.js')
  assert.deepEqual([...covered, ...AUTOMATIC].sort(), Object.values(HYPOTHESES).flat().sort(), 'every probe is shown: automatic or under a step')
  assert.equal(pickLang(null, 'ru-RU'), 'ru')
  assert.equal(pickLang(null, 'de-DE'), 'uz')
  assert.equal(pickLang('en', 'ru'), 'en')
  assert.equal(translate('en', 'warmProgress', { n: 2 }), '2 of 3 measured')
})
