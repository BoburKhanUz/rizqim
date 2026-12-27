// The test page: runs the automatic probes by itself, walks a person through the manual steps, shows every result
// as pass or fail with its number, and shares the whole result with one button.
import { deviceClass, gate, hypothesisTable, reportText, runProbe, seal } from './core.js'
import { LANGS, pickLang, translate } from './i18n.js'
import { AUTOMATIC, PERF_DEFS, PROBES, coldResult, perfResults } from './probes.js'
import { MANUAL_STEPS } from './steps.js'

const build = window.SPIKE_BUILD || { serverUrl: '', firebase: false, commit: 'dev', builtAt: '' }
const $ = (id) => document.getElementById(id)
const load = (key, fallback) => {
  try {
    return JSON.parse(localStorage.getItem(key)) ?? fallback
  } catch {
    return fallback
  }
}
const save = (key, value) => localStorage.setItem(key, JSON.stringify(value))

// --- native -----------------------------------------------------------------------------------------------------------
const register = window.capacitorExports?.registerPlugin
const plugin = (name) => (register ? register(name) : null)
const native = {
  available: () => window.Capacitor?.isNativePlatform?.() === true,
  App: plugin('App'),
  Browser: plugin('Browser'),
  Push: plugin('PushNotifications'),
  Keyboard: plugin('Keyboard'),
  Share: plugin('Share'),
  Secure: plugin('SecureStorage'),
  Device: plugin('SpikeDevice'),
}

// --- state ------------------------------------------------------------------------------------------------------------
let lang = pickLang(localStorage.getItem('spike.lang'), navigator.language)
let results = load('spike.results', {})
let device = null
let busy = null // id of the manual step that runs now
const t = (key, vars) => translate(lang, key, vars)
const probeById = Object.fromEntries(PROBES.map((probe) => [probe.id, probe]))

function record(id, result) {
  results = { ...results, [id]: { ...result, at: new Date().toISOString() } }
  save('spike.results', results)
  render()
}

const flow = {
  get: () => load('spike.flow', null),
  set: (value) => save('spike.flow', value),
  clear: () => localStorage.removeItem('spike.flow'),
}

// --- what the probes may do to the screen -------------------------------------------------------------------------------
const notice = (text) => {
  $('notice').textContent = text || ''
  $('notice').hidden = !text
  if (text) $('notice').scrollIntoView({ block: 'start' })
}
const stage = (build_) => {
  const box = $('stage')
  box.replaceChildren()
  box.hidden = false
  const parts = build_(box)
  return { ...parts, close: () => { box.hidden = true; box.replaceChildren() } }
}
const ui = {
  say: (key, vars) => notice(t(key, vars)),
  keyboardStage: () => stage((box) => {
    const text = document.createElement('p')
    text.textContent = t('h_keyboard')
    const field = document.createElement('input')
    field.className = 'field'
    field.type = 'text'
    field.inputMode = 'text'
    field.autocomplete = 'off'
    const button = document.createElement('button')
    button.className = 'bottom-button'
    button.type = 'button'
    button.textContent = '▬▬▬'
    box.append(text, field, button)
    return { field, button }
  }),
  stripStage: () => stage((box) => {
    const text = document.createElement('p')
    text.textContent = t('h_stripDrag')
    const strip = document.createElement('div')
    strip.className = 'strip'
    for (let i = 0; i < 14; i += 1) strip.append(document.createElement('span'))
    box.append(text, strip)
    requestAnimationFrame(() => { strip.scrollLeft = strip.scrollWidth })
    return { strip }
  }),
}

const context = () => ({
  build,
  server: build.serverUrl || '',
  native,
  device: async () => {
    device = await native.Device.info()
    return device
  },
  flow,
  ui,
})

// --- running ------------------------------------------------------------------------------------------------------------
async function run(id, carried = []) {
  const def = probeById[id]
  record(id, { id, status: 'running', steps: carried })
  const result = await runProbe(def, context(), carried)
  record(id, result)
  // A probe that ended the process continues when the app is opened again; anything else is finished
  if (result.status !== 'running') {
    if (flow.get()?.id === id) flow.clear()
    notice('')
  }
  return result
}

async function runStep(step) {
  if (busy) return
  busy = step.id
  render()
  try {
    if (step.kind === 'perf') {
      if (!native.available() && !window.SPIKE_ALLOW_PERF_IN_BROWSER) {
        for (const id of step.probes) record(id, seal(PERF_DEFS[id], { status: 'blocked', reason: 'not inside the app (no native bridge)' }))
        return
      }
      notice(t('perfBusy'))
      localStorage.removeItem('spike.perf')
      localStorage.setItem('spike.mode', 'perf')
      location.href = '/'
      return
    }
    if (step.kind === 'cold') {
      if (!native.available()) {
        record('coldStart', seal(PERF_DEFS.coldStart, { status: 'blocked', reason: 'not inside the app (no native bridge)' }))
        return
      }
      save('spike.cold', { launches: [] })
      localStorage.setItem('spike.mode', 'cold')
      record('coldStart', { id: 'coldStart', status: 'running', steps: [] })
      notice(t('closing'))
      await native.Device.kill({ delayMs: 2500 })
      return
    }
    flow.clear()
    let result = await run(step.id)
    for (let next = step.then; result.status === 'pass' && next; next = null) result = await run(next)
  } finally {
    busy = null
    render()
  }
}

async function resume() {
  // Results the Mini App left behind (spike-boot.js)
  const cls = deviceClass(device)
  const perf = load('spike.perf', null)
  if (perf) {
    localStorage.removeItem('spike.perf')
    const { steps, results: found } = perfResults(perf, cls)
    for (const [id, raw] of Object.entries(found)) record(id, { ...seal(PERF_DEFS[id], raw, steps), extra: id === 'catalog' ? { run: { ...perf, frames: undefined } } : undefined })
  }
  const cold = load('spike.cold', null)
  if (cold) {
    const { steps, result } = coldResult(cold, cls)
    const sealed = seal(PERF_DEFS.coldStart, result, steps)
    if (sealed.status !== 'idle' || results.coldStart?.status === 'running') record('coldStart', { ...sealed, extra: { launches: cold.launches } })
    if (sealed.status !== 'idle') localStorage.removeItem('spike.cold')
  }

  // A probe that ended the process on purpose: its next phase
  const pending = flow.get()
  if (pending && probeById[pending.id]) {
    busy = pending.id
    render()
    try {
      const step = MANUAL_STEPS.find((entry) => entry.probes.includes(pending.id))
      let result = await run(pending.id, pending.steps || [])
      if (result.status !== 'running') flow.clear()
      for (let next = step?.then; result.status === 'pass' && next; next = null) result = await run(next)
    } finally {
      busy = null
      render()
    }
  }
  // Anything still marked running belongs to a run that did not come back
  for (const [id, result] of Object.entries(results)) {
    if (result.status === 'running' && flow.get()?.id !== id && !(id === 'coldStart' && load('spike.cold', null))) record(id, { id, status: 'idle', steps: [], detail: 'did not finish' })
  }
}

async function runAutomatic() {
  for (const id of AUTOMATIC) await run(id)
}

// --- sharing ------------------------------------------------------------------------------------------------------------
async function send() {
  const payload = { build, device, results, table: hypothesisTable(results), gate: gate(results), sentAt: new Date().toISOString() }
  const text = `${reportText(results, device, build)}\n\nJSON\n${JSON.stringify(payload)}`
  if (build.serverUrl) {
    fetch(`${build.serverUrl}/spike/report`, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(payload) })
      .then((answer) => answer.status === 201 && notice(t('sentServer')))
      .catch(() => {})
  }
  if (native.available()) {
    try {
      await native.Share.share({ title: 'RIZQIM C1-E', text, dialogTitle: t('send') })
      return
    } catch {
      // the sheet was closed or is missing: the text is still shown below
    }
  }
  $('report-box').hidden = false
  $('report-hint').textContent = t('copyFallback')
  $('report-text').value = text
  try {
    await navigator.clipboard.writeText(text)
    notice(t('copied'))
  } catch {
    $('report-text').select()
  }
}

// --- drawing ------------------------------------------------------------------------------------------------------------
function row(id) {
  const result = results[id] || { status: 'idle' }
  const line = document.createElement('div')
  line.className = 'row'
  line.dataset.probe = id
  line.dataset.status = result.status
  const name = document.createElement('span')
  name.className = 'name'
  name.textContent = t(`n_${id}`)
  const value = document.createElement('span')
  value.className = 'value'
  value.textContent = Number.isFinite(result.value) ? `${result.value} ${result.unit}` : ''
  const badge = document.createElement('span')
  badge.className = 'badge'
  badge.textContent = t(`status_${result.status}`)
  const detail = document.createElement('span')
  detail.className = 'detail'
  detail.textContent = result.reason || result.detail || ''
  line.append(name, value, badge, detail)
  return line
}

function render() {
  document.documentElement.lang = lang
  $('title').textContent = t('title')
  $('intro').textContent = t('intro')
  $('auto-title').textContent = t('auto')
  $('manual-title').textContent = t('manual')
  $('send').textContent = t('send')
  $('send-hint').textContent = t('sendHint')
  $('browse').textContent = t('browse')
  $('browse-hint').textContent = t('browseHint')
  $('device').textContent = device
    ? `${device.manufacturer} ${device.model} · Android ${device.release} · ${device.totalRamMb} MB · WebView ${device.webViewVersion} · ${String(build.commit).slice(0, 8)}`
    : `${String(build.commit).slice(0, 8)} · ${build.serverUrl || '—'}`
  const state = gate(results)
  $('gate').dataset.gate = state
  $('gate').textContent = t(`gate_${state}`)

  $('langs').replaceChildren(...LANGS.map((code) => {
    const button = document.createElement('button')
    button.type = 'button'
    button.textContent = code.toUpperCase()
    button.setAttribute('aria-pressed', String(code === lang))
    button.addEventListener('click', () => {
      lang = code
      localStorage.setItem('spike.lang', code)
      render()
    })
    return button
  }))

  $('auto').replaceChildren(...AUTOMATIC.map((id) => {
    const item = document.createElement('li')
    item.append(row(id))
    return item
  }))

  const settled = (step) => step.probes.every((id) => ['pass', 'warn', 'fail', 'blocked'].includes(results[id]?.status))
  const nextStep = MANUAL_STEPS.find((step) => !settled(step) && step.kind !== 'chained')
  $('manual').replaceChildren(...MANUAL_STEPS.map((step) => {
    const item = document.createElement('li')
    item.dataset.step = step.id
    item.dataset.next = String(step === nextStep)
    const how = document.createElement('p')
    how.className = 'how'
    how.textContent = t(`h_${step.id}`)
    item.append(how)
    if (step.kind !== 'chained') {
      const button = document.createElement('button')
      button.type = 'button'
      button.textContent = settled(step) ? t('again') : t('start')
      button.disabled = busy !== null
      button.addEventListener('click', () => runStep(step))
      item.append(button)
    }
    item.append(...step.probes.map(row))
    return item
  }))
}

// --- start --------------------------------------------------------------------------------------------------------------
$('send').addEventListener('click', send)
$('browse').addEventListener('click', () => {
  localStorage.setItem('spike.mode', 'browse')
  location.href = '/'
})
render()

async function start() {
  if (native.available()) {
    try {
      device = await native.Device.info()
    } catch {
      device = null
    }
  }
  render()
  await resume()
  await runAutomatic()
}
window.spikeReady = start()
