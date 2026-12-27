#!/usr/bin/env node
// The platform boundary of the customer app (src/platform): one source, two builds (the Telegram Mini App and the
// installed app). Fails when a file outside src/platform reaches the host directly:
//   - window.Telegram / Telegram.WebApp / TelegramWebviewProxy
//   - @twa-dev/* (Telegram's SDK) or @capacitor/* (the native shell)
//   - the raw WebApp object: an import or re-export of a binding named `tg` or `WebApp`, from any module, or of the
//     whole lib/telegram module (import * as, export * from, import())
//   - the native shell's global (`Capacitor`)
//   - a file of one build (src/platform/telegram, src/platform/app) by its path: only the build-time alias
//     `#platform-impl` may choose between them, and only the files listed in SHIMS may use that alias
// and, inside src/platform, when one build's folder reaches for the other's host.
//
// Unit tests (*.test.ts(x), src/test/**) are not checked: they stand in for the host (a fake `tg`, a fake
// window.Telegram). Comments are not checked: a line that is only a comment, and /* blocks */. A `//` after code on
// the same line is read as code (it may be JSX text or the end of a regex), so keep host names out of such comments.
//
//   node scripts/check-platform-boundary.mjs [root]      (root: the folder that holds src/, default: the Mini App)
import { readdirSync, readFileSync, statSync } from 'node:fs'
import { dirname, join, relative, resolve, sep } from 'node:path'
import { fileURLToPath } from 'node:url'

const root = resolve(process.argv[2] ?? join(dirname(fileURLToPath(import.meta.url)), '..'))
const src = join(root, 'src')

// The files that keep an old module name alive and hand it to the build's own implementation
export const SHIMS = [
  'src/lib/telegram.ts',
  'src/lib/twa.ts',
  'src/lib/session.ts',
  'src/lib/userStorage.ts',
  'src/lib/launch.ts',
  'src/lib/launchStart.ts',
  'src/lib/leaveAccount.ts',
  'src/hooks/useTelegramAuth.ts',
  'src/services/api.ts',
]

const GLOBAL = String.raw`\b(?:window|globalThis|self)\b`
const TELEGRAM_GLOBAL = new RegExp(
  [
    String.raw`${GLOBAL}\s*(?:\?\.|\.)\s*Telegram\b`, // window.Telegram, globalThis?.Telegram
    String.raw`\bTelegram\s*(?:\?\.|\.)\s*WebApp\b`,
    String.raw`\bTelegramWebviewProxy\b`,
    '[\'"`]Telegram[\'"`]\\s*\\]', // window['Telegram']
    String.raw`\{[^}]*\bTelegram\b[^}]*\}\s*=\s*\(*\s*${GLOBAL}`, // const { Telegram } = window
  ].join('|'),
)
// import * as T from '…/telegram' / export * from './telegram' / import('…/telegram'): the module that exports `tg`
const TELEGRAM_MODULE = String.raw`['"\`](?:[^'"\`]*\/)?telegram['"\`]`
const WHOLE_TELEGRAM_MODULE = new RegExp(
  String.raw`\b(?:import|export)\s*(?:type\s+)?\*\s*(?:as\s+[\w$]+\s*)?from\s*${TELEGRAM_MODULE}|\bimport\s*\(\s*${TELEGRAM_MODULE}`,
)

const RULES_OUTSIDE = [
  { name: 'window.Telegram', pattern: TELEGRAM_GLOBAL },
  { name: '@twa-dev/*', pattern: /['"`]@twa-dev\// },
  { name: '@capacitor/* or the Capacitor global', pattern: /['"`]@capacitor\/|\bCapacitor\b/ },
  { name: 'the whole lib/telegram module', pattern: WHOLE_TELEGRAM_MODULE },
  // import { tg } / import { x as tg } / import { tg as x } / export { tg } / import WebApp from / import type WebApp from
  { name: 'raw tg / WebApp binding', pattern: /\b(?:import|export)\s+(?:type\s+)?(?:\{[^}]*\b(?:tg|WebApp)\b[^}]*\}|(?:tg|WebApp)\b\s*(?:,|from))/ },
  { name: 'a build folder by path', pattern: /from\s+['"][^'"]*platform\/(?:telegram|app)(?:\/|['"])|import\(\s*['"][^'"]*platform\/(?:telegram|app)(?:\/|['"])/ },
]
const ALIAS = { name: '#platform-impl outside the shims', pattern: /['"]#platform-impl(?:\/|['"])/ }

const RULES_INSIDE = {
  // The app build never holds Telegram's SDK or objects, the Telegram build never the native shell
  'src/platform/app/': [
    { name: 'Telegram in the app build', pattern: new RegExp(TELEGRAM_GLOBAL.source + String.raw`|['"\`]@twa-dev\/|lib\/telegram['"\`]|platform\/telegram\/|\.\.\/telegram\/`) },
  ],
  'src/platform/telegram/': [
    { name: 'the native shell in the Telegram build', pattern: /['"`]@capacitor\/|\bCapacitor\b|platform\/app\/|\.\.\/app\// },
  ],
}
// What both builds share must not name either host
const RULES_SHARED = [
  { name: 'a host in the shared platform code', pattern: new RegExp(TELEGRAM_GLOBAL.source + String.raw`|['"\`]@twa-dev\/|['"\`]@capacitor\/|\bCapacitor\b|\.\/(?:telegram|app)\/`) },
]

function* walk(dir) {
  for (const name of readdirSync(dir)) {
    const path = join(dir, name)
    if (statSync(path).isDirectory()) yield* walk(path)
    else if (/\.(?:ts|tsx|mts|cts|js|jsx)$/.test(name)) yield path
  }
}

// Blanks out comments (keeps the line count). Errs on the side of checking: strings and regex literals are kept
// whole, and `//` is a comment only where the line has nothing but whitespace before it.
function withoutComments(text) {
  let out = ''
  let i = 0
  let quote = null
  let lineHasCode = false
  let last = '' // the last character of code that is not whitespace: tells a regex literal from a division
  while (i < text.length) {
    const c = text[i]
    const next = text[i + 1]
    if (c === '\n') lineHasCode = false
    if (quote) {
      out += c
      if (c === '\\') {
        out += next ?? ''
        i += 2
        continue
      }
      if (c === quote) quote = null
      i++
    } else if (c === '"' || c === "'" || c === '`') {
      quote = c
      out += c
      last = c
      lineHasCode = true
      i++
    } else if (c === '/' && next === '/' && !lineHasCode) {
      while (i < text.length && text[i] !== '\n') i++
    } else if (c === '/' && next === '*') {
      const end = text.indexOf('*/', i + 2)
      const stop = end === -1 ? text.length : end + 2
      out += text.slice(i, stop).replace(/[^\n]/g, ' ')
      i = stop
    } else if (c === '/' && next !== '/' && (last === '' || '(,=:[!&|?{};'.includes(last))) {
      // A regex literal: kept whole up to its closing slash (a slash inside [...] does not close it)
      let end = i + 1
      let inClass = false
      while (end < text.length && text[end] !== '\n' && (inClass || text[end] !== '/')) {
        if (text[end] === '\\') end++
        else if (text[end] === '[') inClass = true
        else if (text[end] === ']') inClass = false
        end++
      }
      out += text.slice(i, end + 1)
      i = end + 1
      last = '/'
      lineHasCode = true
    } else {
      out += c
      if (!/\s/.test(c)) {
        last = c
        lineHasCode = true
      }
      i++
    }
  }
  return out
}

const isTest = (file) => /\.test\.(?:ts|tsx)$/.test(file) || file.startsWith('src/test/')

const failures = []
let checked = 0
for (const path of walk(src)) {
  const file = relative(root, path).split(sep).join('/')
  if (isTest(file)) continue
  checked++
  const lines = withoutComments(readFileSync(path, 'utf8')).split('\n')
  let rules
  if (!file.startsWith('src/platform/')) {
    rules = SHIMS.includes(file) ? RULES_OUTSIDE : [...RULES_OUTSIDE, ALIAS]
  } else {
    const own = Object.entries(RULES_INSIDE).find(([prefix]) => file.startsWith(prefix))
    rules = own ? own[1] : RULES_SHARED
  }
  // Statements can span lines (a long import list): each rule also sees the file as one line
  const whole = lines.join(' ')
  for (const rule of rules) {
    let found = false
    lines.forEach((line, index) => {
      if (rule.pattern.test(line)) {
        found = true
        failures.push(`${file}:${index + 1}: ${rule.name}: ${line.trim().slice(0, 140)}`)
      }
    })
    if (!found && rule.pattern.test(whole)) failures.push(`${file}: ${rule.name} (a statement over several lines)`)
  }
}

if (failures.length > 0) {
  const files = new Set(failures.map((line) => line.split(':')[0]))
  console.error(`Platform boundary: ${failures.length} violation(s) in ${files.size} file(s). Only src/platform may talk to the host.\n`)
  for (const failure of failures) console.error(`  ${failure}`)
  process.exit(1)
}
console.log(`Platform boundary: ok (${checked} files).`)
