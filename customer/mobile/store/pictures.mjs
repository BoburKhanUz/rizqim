// The pictures of the Play listing, made from the app itself: the icon, and for each language the wide picture and the
// screenshots. The app is the sample build (VITE_DEMO): invented stores and dishes, drawn pictures, no real person, no
// company's name, no server. Nothing is painted over a screen; only the sample's own band is taken off.
//   node store/pictures.mjs [folder]        default: store/pictures (not in git)
// Needs `npm ci` in customer/miniapp and its Chromium (npx playwright install chromium, or PW_CHROMIUM_PATH).
import { spawnSync } from 'node:child_process'
import { existsSync, mkdirSync, mkdtempSync, readFileSync, rmSync, writeFileSync } from 'node:fs'
import { createServer } from 'node:http'
import { createRequire } from 'node:module'
import { tmpdir } from 'node:os'
import { extname, join, normalize, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'
import { WIDE, ICON, SCREEN, iconSvg, pngProblems, widePage } from './pictureRules.mjs'

const here = fileURLToPath(new URL('.', import.meta.url))
const miniapp = resolve(here, '../../miniapp')
const out = resolve(process.argv[2] ?? join(here, 'pictures'))
const mark = readFileSync(resolve(here, '../android/app/src/main/res/drawable/ic_mark.xml'), 'utf8')
const { chromium } = createRequire(join(miniapp, 'package.json'))('@playwright/test')

const TYPES = { '.html': 'text/html', '.js': 'text/javascript', '.css': 'text/css', '.svg': 'image/svg+xml', '.png': 'image/png', '.webp': 'image/webp', '.woff2': 'font/woff2' }
const LANGUAGES = {
  uz: { locale: 'uz-UZ', line: "Yaqin restoranlardan taom", store: 'Bahor Choyxona', dish: 'Lavash' },
  ru: { locale: 'ru-RU', line: 'Еда из ресторанов рядом', store: 'Чайхана Бахор', dish: 'Лаваш' },
  en: { locale: 'en-US', line: 'Food from places near you', store: 'Bahor Tea House', dish: 'Lavash wrap' },
}

const work = mkdtempSync(join(tmpdir(), 'rizqim-store-'))
const app = join(work, 'app')
const built = spawnSync('npx', ['vite', 'build', '--mode', 'app', '--outDir', app, '--emptyOutDir'], {
  cwd: miniapp,
  env: { ...process.env, VITE_DEMO: 'true', VITE_API_URL: '', VITE_FAKE_NATIVE: '', VITE_APP_DEBUG: '' },
  stdio: ['ignore', 'ignore', 'inherit'],
})
const server = createServer((request, response) => {
  const path = normalize(new URL(request.url, 'http://x').pathname)
  const file = join(app, path)
  const found = extname(path) !== '' && existsSync(file) ? file : join(app, 'index.html')
  response.setHeader('Content-Type', TYPES[extname(found)] ?? 'application/octet-stream')
  response.end(readFileSync(found))
})

const problems = []
function keep(name, bytes, rule) {
  problems.push(...pngProblems(bytes, rule).map((problem) => `${name}: ${problem}`))
  mkdirSync(resolve(out, name, '..'), { recursive: true })
  writeFileSync(join(out, name), bytes)
}

let browser
try {
  if (built.status !== 0) throw new Error('the sample build failed')
  await new Promise((ready) => server.listen(0, '127.0.0.1', ready))
  const origin = `http://127.0.0.1:${server.address().port}`
  browser = await chromium.launch({ executablePath: process.env.PW_CHROMIUM_PATH || undefined })

  const drawn = await browser.newPage({ viewport: { width: ICON.width, height: ICON.height } })
  await drawn.setContent(`<body style="margin:0">${iconSvg(mark, ICON.width)}`)
  keep('icon-512.png', await drawn.screenshot({ omitBackground: true }), ICON)

  for (const [language, { locale, line, store, dish }] of Object.entries(LANGUAGES)) {
    await drawn.setViewportSize({ width: WIDE.width, height: WIDE.height })
    await drawn.setContent(widePage(mark, line, ['osh', 'lavash', 'somsa', 'pitsa'].map((name) => readFileSync(join(miniapp, `src/platform/app/native/demo/pictures/${name}.svg`), 'utf8'))))
    keep(`${language}/feature-1024x500.png`, await drawn.screenshot(), WIDE)

    // 432 x 768 points, two and a half pixels each: 1080 x 1920
    const context = await browser.newContext({ viewport: { width: SCREEN.width / 2.5, height: SCREEN.height / 2.5 }, deviceScaleFactor: 2.5, isMobile: true, hasTouch: true, locale, timezoneId: 'Asia/Tashkent', reducedMotion: 'reduce', colorScheme: 'light' })
    const page = await context.newPage()
    await page.clock.install({ time: new Date('2026-10-14T12:30:00+05:00') })
    let number = 0
    const shoot = async (name) => {
      // No band, and no toast of a moment ago. The cart's button and the tabs under it meet at half a pixel, which would be
      // left see-through: the ground of the one goes a point under the other
      await page.addStyleTag({ content: '[data-testid="demo-band"]{display:none!important}:root{--rz-tg-content-top:0px!important}[data-testid="main-button"]{box-shadow:0 1px 0 white}' })
      await page.evaluate(() => document.activeElement?.blur?.())
      await page.waitForTimeout(1500)
      keep(`${language}/${++number}-${name}.png`, await page.screenshot(), SCREEN)
    }

    const scrollTo = (locator, above) => locator.evaluate((element, gap) => window.scrollBy(0, element.getBoundingClientRect().top - gap), above)

    await page.goto(origin)
    await page.getByRole('heading', { name: store, level: 3 }).first().waitFor()
    await page.locator('[data-testid="consent-notice"] button').click()
    await scrollTo(page.getByRole('heading', { level: 2 }).first(), 24)
    await shoot('home')

    await page.goto(`${origin}/store/f0000000-0000-4000-8000-000000000002`)
    await page.getByRole('heading', { name: dish, exact: true }).first().waitFor()
    await scrollTo(page.getByRole('heading', { name: dish, exact: true }).first(), 180)
    await shoot('menu')
    await page.getByRole('listitem').filter({ has: page.getByRole('heading', { name: dish, exact: true }) }).getByRole('button').last().click()
    const sheet = page.getByRole('dialog')
    // The size and how hot it is
    await sheet.getByRole('radiogroup').first().getByRole('radio').last().click()
    await sheet.getByRole('radio').last().click()
    await shoot('dish')
    await sheet.getByRole('button').last().click()
    await sheet.waitFor({ state: 'detached' })

    await page.goto(`${origin}/cart`)
    // The total is on the button, once it is counted
    const order = page.getByTestId('main-button').getByRole('button')
    await order.filter({ hasText: /\d/ }).waitFor()
    await shoot('cart')
    await order.click()
    await page.getByText('#N2').waitFor()
    // Three minutes later the courier is on the way
    await page.clock.fastForward(200_000)
    await page.goto(`${origin}/orders`)
    // The order's own page is not opened: the sample seller's telephone number is there, and it may be somebody's
    await page.getByRole('link', { name: /#N2: / }).waitFor()
    await shoot('order')
    await context.close()
  }
} finally {
  await browser?.close()
  server.close()
  rmSync(work, { recursive: true, force: true })
}
if (problems.length > 0) {
  console.error(problems.join('\n'))
  process.exit(1)
}
console.log(`${out}`)
