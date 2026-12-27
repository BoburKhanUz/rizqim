// The rules of the test page, free of the DOM and of the native bridge so that tests can run them anywhere.
//
// Statuses: idle (not carried out), running, pass, warn (amber, speed only), fail, blocked (could not be carried out
// here, with the reason). A result becomes pass or warn only through seal(): it needs a finite number, its unit, and
// every step the probe declares to have been recorded during this very run.

export const STATUSES = ['idle', 'running', 'pass', 'warn', 'fail', 'blocked']

// Above FAIL_FACTOR times a limit (below limit / FAIL_FACTOR when higher is better) a speed number is red.
export const FAIL_FACTOR = 1.5

// Plan section 3.10. `low` is the cheapest class of phone (2 GB), `mid` the second phone.
export const LIMITS = {
  coldStartMs: { low: 4000, mid: 2500, better: 'lower' },
  warmStartMs: { low: 1000, mid: 1000, better: 'lower' },
  tapMs: { low: 100, mid: 100, better: 'lower' },
  transitionMs: { low: 300, mid: 300, better: 'lower' },
  scrollFps: { low: 50, mid: 50, better: 'higher' },
  longestFrameMs: { low: 100, mid: 100, better: 'lower' },
}

// The plan's table of assumptions (3.10) and the probes that answer each. E17 and E18 have none: a page cannot show
// them (see docs/CUSTOMER_APP_SPIKE.md), so the app reports them as "outside the app", never as confirmed.
export const HYPOTHESES = {
  E1: ['shell', 'cors', 'catalog'],
  E2: ['keystore', 'session'],
  E3: ['payReturn'],
  E4: ['push'],
  E5: ['keyboard'],
  E6: ['back', 'stripDrag'],
  E7: ['insets'],
  E8: ['coldStart', 'warmStart', 'tap', 'transition', 'scroll', 'longFrame'],
  E9: ['fontScale'],
  E10: ['geolocation'],
  E11: ['oldWebView'],
  E12: ['csp'],
  E13: ['cache304'],
  E14: ['realtime'],
  E15: ['refreshKill'],
  E16: ['edgeBack'],
  E17: [],
  E18: [],
}

// Plan 3.10, the red line: one of these refuted stops wave 2 whatever the speed is
export const MUST_HOLD = ['E2', 'E3', 'E5', 'E6']

const SPEED_PROBES = HYPOTHESES.E8

export function deviceClass(info) {
  if (!info || !Number.isFinite(info.totalRamMb)) return 'low'
  return info.lowRam || info.totalRamMb <= 2600 ? 'low' : 'mid'
}

export function band(metric, value, cls = 'low') {
  const rule = LIMITS[metric]
  if (!rule) throw new Error(`unknown metric ${metric}`)
  if (!Number.isFinite(value)) throw new Error(`${metric}: not a number`)
  const limit = rule[cls] ?? rule.low
  if (rule.better === 'higher') {
    const redLine = limit / FAIL_FACTOR
    return { status: value >= limit ? 'pass' : value >= redLine ? 'warn' : 'fail', limit, redLine }
  }
  const redLine = limit * FAIL_FACTOR
  return { status: value <= limit ? 'pass' : value <= redLine ? 'warn' : 'fail', limit, redLine }
}

export function seal(def, raw, steps = []) {
  const done = [...steps]
  const base = { id: def.id, steps: done }
  if (!raw || typeof raw !== 'object') return { ...base, status: 'fail', detail: 'the probe returned nothing' }
  const { status, value, unit, detail, reason } = raw
  const number = Number.isFinite(value) && typeof value === 'number'
  const extra = raw.extra === undefined ? {} : { extra: raw.extra }

  if (status === 'idle') return { ...base, ...extra, status, detail: detail || '' }
  if (status === 'blocked') {
    if (typeof reason !== 'string' || reason.trim() === '') return { ...base, status: 'fail', detail: 'blocked without a reason' }
    return { ...base, ...extra, status, reason, detail: detail || '' }
  }
  if (status === 'fail') {
    return { ...base, ...extra, status, ...(number ? { value, unit: unit || '' } : {}), detail: detail || 'failed' }
  }
  if (status === 'pass' || status === 'warn') {
    const missing = (def.requires || []).filter((step) => !done.includes(step))
    if (missing.length > 0) return { ...base, status: 'fail', detail: `not carried out: ${missing.join(', ')}` }
    if (!number) return { ...base, status: 'fail', detail: 'no measurement' }
    if (typeof unit !== 'string' || unit === '') return { ...base, status: 'fail', detail: 'no unit' }
    return { ...base, ...extra, status, value, unit, detail: detail || '' }
  }
  return { ...base, status: 'fail', detail: `unknown status ${String(status)}` }
}

export function median(values) {
  const sorted = values.filter(Number.isFinite).sort((a, b) => a - b)
  if (sorted.length === 0) return null
  const middle = Math.floor(sorted.length / 2)
  return sorted.length % 2 ? sorted[middle] : (sorted[middle - 1] + sorted[middle]) / 2
}

export function percentile(values, p) {
  const sorted = values.filter(Number.isFinite).sort((a, b) => a - b)
  if (sorted.length === 0) return null
  const position = (sorted.length - 1) * p
  const low = Math.floor(position)
  const high = Math.ceil(position)
  return sorted[low] + (sorted[high] - sorted[low]) * (position - low)
}

const round = (value, digits = 0) => Math.round(value * 10 ** digits) / 10 ** digits

export function frameStats(deltas) {
  const frames = deltas.filter((delta) => Number.isFinite(delta) && delta > 0)
  if (frames.length === 0) return { medianFps: null, longestMs: null, over100: 0, frames: 0 }
  return {
    medianFps: 1000 / median(frames),
    longestMs: Math.max(...frames),
    over100: frames.filter((delta) => delta > 100).length,
    frames: frames.length,
  }
}

const judged = (metric, value, cls, unit, digits = 0) => {
  const { status, limit, redLine } = band(metric, value, cls)
  return { status, value: round(value, digits), unit, detail: `limit ${round(limit, 1)} ${unit}, red beyond ${round(redLine, 1)} ${unit}` }
}

// What the automatic run inside the Mini App measured (www/spike-boot.js) → the four speed probes
export function perfVerdicts(run, cls) {
  const idle = (detail) => ({ status: 'idle', detail })
  const taps = (run.taps || []).filter(Number.isFinite)
  const transitions = (run.transitions || []).filter(Number.isFinite)
  const stats = frameStats(run.frames || [])
  const scrolled = Number.isFinite(run.scrollSeconds) && run.scrollSeconds >= 5 && stats.frames >= 60
  return {
    tap: taps.length >= 3 ? judged('tapMs', percentile(taps, 0.75), cls, 'ms') : idle('fewer than 3 taps measured'),
    transition: transitions.length >= 3 ? judged('transitionMs', median(transitions), cls, 'ms') : idle('fewer than 3 page changes measured'),
    scroll: scrolled ? judged('scrollFps', stats.medianFps, cls, 'fps', 1) : idle('less than 5 s of scrolling measured'),
    longFrame: scrolled
      ? { ...judged('longestFrameMs', stats.longestMs, cls, 'ms'), detail: `${stats.over100} frames over 100 ms in ${round(run.scrollSeconds, 1)} s` }
      : idle('less than 5 s of scrolling measured'),
  }
}

export const COLD_SAMPLES = 5

export function coldStartVerdict(samples, cls) {
  const taken = (samples || []).filter(Number.isFinite)
  if (taken.length < COLD_SAMPLES) return { status: 'idle', detail: `${taken.length} of ${COLD_SAMPLES} launches measured` }
  return { ...judged('coldStartMs', median(taken), cls, 'ms'), extra: { samples: taken } }
}

const UUID = /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/

export function parsePayLink(url, scheme = 'rizqim') {
  if (typeof url !== 'string') return null
  const match = new RegExp(`^${scheme}://pay/([^/?#]+)$`, 'i').exec(url.trim())
  if (!match) return null
  const uuid = match[1].toLowerCase()
  return UUID.test(uuid) ? uuid : null
}

export function webViewMajor(version) {
  if (typeof version !== 'string') return null
  const match = /Chrome\/(\d+)\./.exec(version) || /^(\d+)\./.exec(version)
  return match ? Number(match[1]) : null
}

// device: SpikeDevice.info(). env / cssVar: what the page reads from env(safe-area-inset-*) and from Capacitor's
// --safe-area-inset-* variables, in CSS pixels. The Mini App pads itself by env(), so env() is what is judged.
export function insetsVerdict(device, env, cssVar) {
  if (!device || !device.systemBars || !Number.isFinite(device.density)) return { status: 'idle', detail: 'no native numbers' }
  const dp = (px) => px / device.density
  const barTop = dp(device.systemBars.top)
  const barBottom = dp(device.systemBars.bottom)
  const viewTop = dp(device.webViewTopPx)
  const viewBottomGap = dp(device.windowHeightPx - device.webViewTopPx - device.webViewHeightPx)
  const offBy = (insets) => Math.max(Math.abs(viewTop + insets.top - barTop), Math.abs(viewBottomGap + insets.bottom - barBottom))
  const withEnv = round(offBy(env), 1)
  const withVar = round(offBy(cssVar), 1)
  const numbers = `bars ${round(barTop)}/${round(barBottom)} dp, WebView offset ${round(viewTop)}/${round(viewBottomGap)} dp, env ${env.top}/${env.bottom}, --safe-area-inset ${cssVar.top}/${cssVar.bottom}`
  const TOLERANCE_DP = 2
  if (withEnv <= TOLERANCE_DP) return { status: 'pass', value: withEnv, unit: 'dp', detail: numbers }
  const hint = withVar <= TOLERANCE_DP ? ' — the --safe-area-inset-* variables are right: the shell must feed them to the page' : ''
  return { status: 'fail', value: withEnv, unit: 'dp', detail: numbers + hint }
}

// systemScale: the system font setting (1 = normal). domRatio: how much larger the page's text is really drawn.
export function fontVerdict(systemScale, domRatio) {
  if (!Number.isFinite(systemScale) || systemScale < 1.1) return { status: 'idle', detail: 'the system font size is normal: enlarge it in the phone settings first' }
  if (!Number.isFinite(domRatio)) return { status: 'fail', detail: 'the text could not be measured' }
  const value = round(domRatio, 2)
  const detail = `system ${round(systemScale, 2)}x, page text ${value}x`
  if (domRatio < 1.05) return { status: 'fail', value, unit: 'x', detail: `${detail}: the WebView ignores the setting` }
  if (domRatio > 1.32) return { status: 'fail', value, unit: 'x', detail: `${detail}: beyond 130%, a cap (textZoom) is needed` }
  return { status: 'pass', value, unit: 'x', detail }
}

// All numbers in CSS pixels of the layout viewport. visibleBottom: the bottom of the visual viewport as the page
// reports it. A keyboard that resizes nothing (neither the page nor the visual viewport) lies over the page, and the
// page cannot see that by itself: then the keyboard's own height says where its top edge is.
export function keyboardVerdict(m) {
  const shrink = m.viewportBefore - m.viewportAfter
  const opened = m.keyboardHeight > 0 || shrink > 100 || m.visibleBottom < m.viewportBefore - 100
  if (!opened) return { status: 'idle', detail: 'the keyboard did not open' }
  const resized = shrink > 100 || m.visibleBottom < m.viewportBefore - 100
  const keyboardTop = resized ? m.visibleBottom : Math.min(m.visibleBottom, m.viewportBefore - m.keyboardHeight)
  const height = round(m.keyboardHeight > 0 ? m.keyboardHeight : Math.max(shrink, m.viewportBefore - m.visibleBottom))
  const detail = `page height ${round(m.viewportBefore)} → ${round(m.viewportAfter)} px, keyboard top at ${round(keyboardTop)} px${resized ? '' : ' (nothing was resized: the keyboard lies over the page)'}, button bottom ${round(m.buttonBottom)} px, field ${round(m.fieldTop)}–${round(m.fieldBottom)} px`
  const buttonSeen = m.buttonBottom <= keyboardTop + 1
  const fieldSeen = m.fieldBottom <= keyboardTop + 1 && m.fieldTop >= 0
  if (buttonSeen && fieldSeen) return { status: 'pass', value: height, unit: 'px', detail }
  return { status: 'fail', value: height, unit: 'px', detail: `${!buttonSeen ? 'the bottom button is under the keyboard' : 'the field is not visible'}; ${detail}` }
}

export function refreshKillVerdict({ recovered, elapsedS, graceS }) {
  const value = round(elapsedS, 1)
  if (recovered) return { status: 'pass', value, unit: 's', detail: `session kept; reopened ${value} s after the refresh was cut (grace ${graceS} s)` }
  const why = elapsedS > graceS ? `reopened after the ${graceS} s grace of the old token` : `the old token was refused inside its ${graceS} s grace`
  return { status: 'fail', value, unit: 's', detail: `signed out: ${why}` }
}

export function hypothesisTable(results) {
  return Object.entries(HYPOTHESES).map(([id, probes]) => {
    const statuses = probes.map((probe) => results[probe]?.status || 'idle')
    const state = probes.length === 0 ? 'outside-the-app'
      : statuses.includes('fail') ? 'refuted'
      : statuses.some((status) => status === 'idle' || status === 'running') ? 'not-measured'
        : statuses.includes('blocked') ? 'blocked'
          : 'confirmed'
    return { id, state, probes }
  })
}

// The gate of the experiment (plan 3.10). Red: a speed number beyond 1.5 times its limit, or one of E2, E3, E5, E6
// refuted; it sends the decision back to the owner (ladder steps 3–4). Anything of these not carried out: incomplete.
export function gate(results) {
  const required = MUST_HOLD.flatMap((id) => HYPOTHESES[id])
  const speed = SPEED_PROBES.map((probe) => results[probe]?.status || 'idle')
  const held = required.map((probe) => results[probe]?.status || 'idle')
  if (speed.includes('fail') || held.includes('fail')) return 'red'
  if ([...speed, ...held].some((status) => status !== 'pass' && status !== 'warn')) return 'incomplete'
  return speed.includes('warn') ? 'amber' : 'green'
}

export function resultLine(id, result) {
  const status = (result?.status || 'idle').toUpperCase()
  const number = Number.isFinite(result?.value) ? ` ${result.value} ${result.unit}` : ''
  const note = result?.reason || result?.detail || ''
  return `${id} ${status}${number}${note ? ` — ${note}` : ''}`
}

export function reportText(results, device, build) {
  const lines = ['RIZQIM customer app experiment (C1-E)']
  lines.push(`build ${String(build?.commit || '?').slice(0, 8)} ${build?.builtAt || ''} server ${build?.serverUrl || '-'}`)
  if (device) {
    lines.push(`phone ${device.manufacturer || ''} ${device.model || '?'}, Android ${device.release || '?'} (API ${device.sdkInt ?? '?'}), RAM ${device.totalRamMb ?? '?'} MB, cores ${device.cores ?? '?'}, WebView ${device.webViewVersion || '?'}, class ${deviceClass(device)}`)
  }
  lines.push(`gate: ${gate(results).toUpperCase()}`)
  for (const row of hypothesisTable(results)) {
    lines.push(`${row.id} ${row.state.toUpperCase()}`)
    for (const probe of row.probes) lines.push(`  ${row.id} ${resultLine(probe, results[probe])}`)
  }
  return lines.join('\n')
}

const TIMEOUT = Symbol('timeout')

// Runs one probe (or one phase of it) and seals what it returns. `carried` are the steps of earlier phases of the
// same run (a probe that ends the process continues after the app is reopened).
export async function runProbe(def, context, carried = []) {
  const steps = [...carried]
  const step = (name) => {
    if (!steps.includes(name)) steps.push(name)
  }
  let raw
  let timer
  try {
    raw = await Promise.race([
      def.run({ ...context, step, steps }),
      new Promise((_, reject) => {
        timer = setTimeout(() => reject(TIMEOUT), def.timeoutMs ?? 15000)
      }),
    ])
  } catch (error) {
    if (error === TIMEOUT) raw = def.manual ? { status: 'idle', detail: 'not completed in time' } : { status: 'fail', detail: `no answer in ${(def.timeoutMs ?? 15000) / 1000} s` }
    else raw = { status: 'fail', detail: String(error?.message || error).slice(0, 300) }
  } finally {
    clearTimeout(timer)
  }
  // A probe that hands over to its next phase is not finished: it stays "running" and keeps its steps
  if (raw && raw.status === 'continues') return { id: def.id, status: 'running', steps, detail: raw.detail || '' }
  return seal(def, raw, steps)
}
