// check-manifest.sh <apk> prod|demo
import { execFileSync } from 'node:child_process'
import { mkdtempSync, readdirSync, readFileSync, rmSync } from 'node:fs'
import { tmpdir } from 'node:os'
import { join, relative } from 'node:path'
import { apkProblems } from './apk-rules.mjs'

const [aapt2, apk, flavor] = process.argv.slice(2)
const manifest = execFileSync(aapt2, ['dump', 'xmltree', '--file', 'AndroidManifest.xml', apk], { encoding: 'utf8', maxBuffer: 16 * 1024 * 1024, stdio: ['ignore', 'pipe', 'inherit'] })
const dir = mkdtempSync(join(tmpdir(), 'rizqim-apk-'))
try {
  execFileSync('unzip', ['-q', apk, 'assets/*', '-d', dir])
  const web = join(dir, 'assets/public')
  const assets = readdirSync(web, { recursive: true, withFileTypes: true })
    .filter((entry) => entry.isFile())
    .map((entry) => join(entry.parentPath, entry.name))
    .map((file) => ({ name: relative(web, file), text: /\.(?:js|html|css|json)$/.test(file) ? readFileSync(file, 'utf8') : undefined }))
  const problems = apkProblems({
    flavor,
    manifest,
    config: JSON.parse(readFileSync(join(dir, 'assets/capacitor.config.json'), 'utf8')),
    indexHtml: readFileSync(join(web, 'index.html'), 'utf8'),
    assets,
  })
  for (const problem of problems) console.error(`FAIL  ${problem}`)
  if (problems.length > 0) process.exitCode = 1
  else console.log(`ok    manifest, settings and web bundle (${flavor})`)
} finally {
  rmSync(dir, { recursive: true, force: true })
}
