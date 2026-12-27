// node --test scripts/*.test.mjs     The boundary check itself: what it must refuse and what it must let through.
import assert from 'node:assert/strict'
import { spawnSync } from 'node:child_process'
import { mkdirSync, mkdtempSync, rmSync, writeFileSync } from 'node:fs'
import { tmpdir } from 'node:os'
import { dirname, join } from 'node:path'
import { test } from 'node:test'
import { fileURLToPath } from 'node:url'

const script = join(dirname(fileURLToPath(import.meta.url)), 'check-platform-boundary.mjs')

function check(files) {
  const root = mkdtempSync(join(tmpdir(), 'boundary-'))
  try {
    for (const [path, text] of Object.entries(files)) {
      mkdirSync(dirname(join(root, path)), { recursive: true })
      writeFileSync(join(root, path), text)
    }
    const run = spawnSync(process.execPath, [script, root], { encoding: 'utf8' })
    return { ok: run.status === 0, output: run.stdout + run.stderr }
  } finally {
    rmSync(root, { recursive: true, force: true })
  }
}

const refused = (name, files, expected) =>
  test(`refuses ${name}`, () => {
    const result = check(files)
    assert.equal(result.ok, false, result.output)
    assert.match(result.output, expected)
  })

refused('window.Telegram outside the platform', { 'src/pages/A.tsx': 'const id = window.Telegram?.WebApp?.initData;\n' }, /src\/pages\/A\.tsx:1: window\.Telegram/)
refused('the SDK outside the platform', { 'src/lib/a.ts': "import '@twa-dev/sdk';\n" }, /@twa-dev/)
refused('the native shell outside the platform', { 'src/lib/a.ts': "import { App } from '@capacitor/app';\n" }, /@capacitor/)
refused('importing the raw tg object', { 'src/pages/A.tsx': "import { hapticFeedback, tg } from '../lib/telegram';\n" }, /raw tg \/ WebApp binding/)
refused('importing tg under another name', { 'src/pages/A.tsx': "import { tg as webApp } from '../lib/telegram';\n" }, /raw tg \/ WebApp binding/)
refused('importing tg in a list over several lines', { 'src/pages/A.tsx': "import {\n  hapticFeedback,\n  tg,\n} from '../lib/telegram';\n" }, /raw tg \/ WebApp binding/)
refused('the WebApp default import', { 'src/lib/a.ts': "import WebApp from './sdk';\n" }, /raw tg \/ WebApp binding/)
refused('re-exporting tg', { 'src/lib/a.ts': "export { tg } from './telegram';\n" }, /raw tg \/ WebApp binding/)
refused('a build folder by its path', { 'src/pages/A.tsx': "import { device } from '../platform/telegram/index';\n" }, /a build folder by path/)
refused('the build alias outside the shims', { 'src/pages/A.tsx': "import { renew } from '#platform-impl/signIn';\n" }, /#platform-impl outside the shims/)
refused('Telegram inside the app build', { 'src/platform/app/index.ts': "import { tg } from '../../lib/telegram';\n" }, /Telegram in the app build/)
refused('the native shell inside the Telegram build', { 'src/platform/telegram/index.ts': "import { Haptics } from '@capacitor/haptics';\n" }, /the native shell in the Telegram build/)
refused('a host in the shared platform code', { 'src/platform/index.ts': "import { device } from './telegram/index';\n" }, /a host in the shared platform code/)

refused('a namespace import of lib/telegram', { 'src/pages/A.tsx': "import * as T from '../lib/telegram';\nexport const x = T.tg;\n" }, /whole lib\/telegram module/)
refused('a dynamic import of lib/telegram', { 'src/pages/A.tsx': "export const x = async () => (await import('../lib/telegram')).tg;\n" }, /whole lib\/telegram module/)
refused('re-exporting all of lib/telegram', { 'src/lib/a.ts': "export * from './telegram';\n" }, /whole lib\/telegram module/)
refused("window['Telegram']", { 'src/pages/A.tsx': "export const x = (window as any)['Telegram'];\n" }, /window\.Telegram/)
refused('globalThis.Telegram', { 'src/pages/A.tsx': 'export const x = globalThis.Telegram;\n' }, /window\.Telegram/)
refused('Telegram destructured from window', { 'src/pages/A.tsx': 'const { Telegram } = window as any;\nexport const x = Telegram;\n' }, /window\.Telegram/)
refused('the Capacitor global', { 'src/pages/A.tsx': 'export const x = (window as any).Capacitor.Plugins;\n' }, /Capacitor/)
refused('@capacitor in a template literal', { 'src/pages/A.tsx': 'export const x = () => import(`@capacitor/app`);\n' }, /@capacitor/)
refused('code after a regex literal that ends in slashes', { 'src/pages/A.tsx': 'export const x = [/^https?:\\/\\//, window.Telegram];\n' }, /window\.Telegram/)
refused('code after JSX text with two slashes', { 'src/pages/A.tsx': 'export const X = () => <p>a // b {window.Telegram?.WebApp ? 1 : 2}</p>;\n' }, /window\.Telegram/)

test('lets the platform, the shims, the tests and comments through', () => {
  const result = check({
    'src/platform/telegram/webapp.ts': "import WebApp from '@twa-dev/sdk';\nexport const tg = window.Telegram?.WebApp || WebApp;\n",
    'src/platform/telegram/chrome.ts': "import { tg } from '../../lib/telegram';\nexport const host = () => tg;\n",
    'src/platform/app/native.ts': "import { Haptics } from '@capacitor/haptics';\nexport const haptics = Haptics;\n",
    'src/platform/index.ts': "export { device as platform } from '#platform-impl/index';\n",
    'src/lib/telegram.ts': "export * from '#platform-impl/webapp';\n",
    'src/pages/A.tsx': "// window.Telegram is the platform's (see @twa-dev/sdk)\n/* import { tg } from '../lib/telegram' */\nimport { hapticFeedback } from '../lib/telegram';\nimport { platform } from '../platform';\nexport const url = 'https://t.me/x';\nexport const go = () => { hapticFeedback(); platform.close(); };\n",
    'src/pages/A.test.tsx': "import { tg } from '../lib/telegram';\nwindow.Telegram = { WebApp: tg };\n",
    'src/test/setup.ts': "window.Telegram = undefined;\n",
  })
  assert.equal(result.ok, true, result.output)
})
