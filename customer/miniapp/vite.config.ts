import { fileURLToPath } from 'node:url'
import { defineConfig, loadEnv, type Plugin, type UserConfig } from 'vite'
import react from '@vitejs/plugin-react'

// node_modules/<package>/ or node_modules/<scope>/<package>/ (works with / and \ separators)
const fromPackages = (...names: string[]) =>
  new RegExp(`node_modules[\\\\/](?:${names.join('|')})[\\\\/]`)

// One source, three builds (src/platform/types.ts):
//   vite build                the Telegram Mini App  -> dist        (as it always was)
//   vite build --mode app     the installed app      -> dist-app    (customer/mobile wraps it; no Telegram SDK, no staff screens)
//   vite build --mode agents  RIZQIM Agents          -> dist-agents (src/agents, a Mini App of its own bot, served at /agents/)
// `#platform-impl` is the folder of the build's own platform implementation.
export const isAppMode = (mode: string): boolean => mode === 'app'
export const isAgentsMode = (mode: string): boolean => mode === 'agents'

const platformDir = (mode: string): string =>
  fileURLToPath(new URL(`./src/platform/${isAppMode(mode) ? 'app' : 'telegram'}/`, import.meta.url))

const originOf = (value: string | undefined): string | null => {
  try {
    return value && /^[a-z][a-z0-9+.-]*:\/\//i.test(value) ? new URL(value).origin : null
  } catch {
    return null
  }
}

const isFakeNative = (env: Record<string, string | undefined>): boolean => env.VITE_FAKE_NATIVE === 'true'

// The sample build of the app (customer/mobile, the `demo` flavour): the same screens with sample data answered inside
// the app, no server and no network
const isDemo = (env: Record<string, string | undefined>): boolean => env.VITE_DEMO === 'true'

const listed = (value: string | undefined): string[] => (value ?? '').split(/[\s,]+/).filter(Boolean)

// What is wrong with the settings of a build, in words for whoever runs it (an empty list: nothing).
//   - the fake native side (VITE_FAKE_NATIVE, the e2e's stand-in for the shell) is the app's test build only: it goes
//     to dist-app-e2e, never to dist-app (the folder customer/mobile wraps), and never into the Telegram build
//   - the app is not on the API's origin: a release needs VITE_API_URL as an absolute https address, or every request
//     and the Content-Security-Policy would point at the package itself
//   - a socket key without VITE_REVERB_HOST: an empty host means the page's own (src/lib/realtime.ts), which in the app is
//     the phone. Without the key the app asks the server (GET /realtime) for both
//   - the sample build (VITE_DEMO) is the app's only, goes to dist-app-demo, and names no server
export function appBuildProblems(mode: string, env: Record<string, string | undefined>): string[] {
  if (!isAppMode(mode)) {
    return [
      ...(isFakeNative(env) ? ['VITE_FAKE_NATIVE=true is for the test build of the app only (vite build --mode app): unset it'] : []),
      ...(isDemo(env) ? ['VITE_DEMO=true is for the sample build of the app only (vite build --mode app): unset it'] : []),
    ]
  }
  if (isDemo(env)) {
    if (isFakeNative(env)) return ['VITE_DEMO and VITE_FAKE_NATIVE are two different builds: set one of them']
    return env.VITE_API_URL?.trim() ? [`the sample build talks to no server: unset VITE_API_URL (now: ${env.VITE_API_URL.trim()})`] : []
  }
  if (isFakeNative(env)) return []
  const problems: string[] = []
  if (!/^https:\/\/[^/]+/i.test(env.VITE_API_URL?.trim() ?? '')) {
    problems.push(`the app build needs VITE_API_URL as an absolute https address (now: ${env.VITE_API_URL?.trim() || 'empty'})`)
  }
  const plain = listed(env.VITE_IMAGE_ORIGINS).filter((origin) => !/^https:\/\//i.test(origin))
  if (env.VITE_REVERB_APP_KEY?.trim() && !env.VITE_REVERB_HOST?.trim()) {
    problems.push('the app build with VITE_REVERB_APP_KEY needs VITE_REVERB_HOST too: set it, or unset the key (the app then asks the server)')
  }
  if (plain.length > 0) problems.push(`VITE_IMAGE_ORIGINS takes https addresses only (now: ${plain.join(', ')})`)
  return problems
}

// The Content-Security-Policy of the installed app (its code is inside the package: nothing is loaded from outside).
// The origins the app talks to are the build's own settings: the API and its socket, the map tiles, Sentry when it is
// on, and the hosts of pictures when they are not on the API's (VITE_IMAGE_ORIGINS: the backend's S3 address).
export function appContentSecurityPolicy(env: Record<string, string | undefined>): string {
  // The sample build reaches nothing outside its package: the browser itself refuses it
  if (isDemo(env)) {
    return [
      `default-src 'self'`,
      `script-src 'self'`,
      `style-src 'self' 'unsafe-inline'`,
      `img-src 'self' data: blob:`,
      `font-src 'self' data:`,
      `connect-src 'none'`,
      `media-src 'self' data: blob:`,
      `object-src 'none'`,
      `base-uri 'self'`,
      `form-action 'none'`,
    ].join('; ')
  }
  const api = originOf(env.VITE_API_URL?.trim())
  // {s} is a subdomain picked per tile: all of the host's subdomains
  const tileUrl = env.VITE_MAP_TILE_URL?.trim()
  const tileOrigin = originOf(tileUrl?.replace(/\{s\}\./g, 'subdomains.').replace(/\{[^}]*\}/g, 'a'))
  const tiles = tileOrigin ? tileOrigin.replace('://subdomains.', '://*.') : 'https://tile.openstreetmap.org'
  // The socket (src/lib/realtime.ts): the build's own host or else the API's, on the build's port. https://… in
  // connect-src does not cover wss://…, so the API's host is always named as a socket too.
  const apiUrl = api ? new URL(api) : null
  const socketHost = env.VITE_REVERB_HOST?.trim() || apiUrl?.hostname
  const socketPort = env.VITE_REVERB_PORT?.trim()
  const secure = (env.VITE_REVERB_SCHEME?.trim() || 'https') === 'https'
  const defaultPort = secure ? '443' : '80'
  const ownSocket = socketHost ? `${secure ? 'wss' : 'ws'}://${socketHost}${socketPort && socketPort !== defaultPort ? `:${socketPort}` : ''}` : null
  const apiSocket = api ? api.replace(/^http/, 'ws') : null
  const sentry = originOf(env.VITE_SENTRY_DSN)
  const images = listed(env.VITE_IMAGE_ORIGINS).map(originOf)
  const list = (...sources: Array<string | null>) => [...new Set(sources.filter((source): source is string => Boolean(source)))].join(' ')
  return [
    `default-src 'self'`,
    `script-src 'self'`,
    // Leaflet and the layout write inline styles
    `style-src 'self' 'unsafe-inline'`,
    `img-src ${list(`'self'`, api, ...images, tiles, 'data:', 'blob:')}`,
    `font-src 'self' data:`,
    `connect-src ${list(`'self'`, api, apiSocket, ownSocket, tiles, sentry)}`,
    `media-src 'self' data: blob:`,
    `object-src 'none'`,
    `base-uri 'self'`,
    `form-action 'none'`,
  ].join('; ')
}

// index.html of the installed app: Telegram's script tag is gone (an outside script would block an offline start), and
// the page carries its Content-Security-Policy. The Telegram build's index.html is not touched.
function appIndexHtml(env: Record<string, string | undefined>): Plugin {
  return {
    name: 'rizqim-app-index-html',
    transformIndexHtml: {
      order: 'pre',
      handler(html, context) {
        const stripped = html.replace(/^[ \t]*<script\b[^>]*telegram-web-app\.js[^>]*><\/script>[ \t]*\r?\n?/m, '')
        if (stripped === html) throw new Error('index.html: the telegram-web-app.js script tag was not found')
        // The dev server works with inline scripts (React refresh): the policy is the built page's
        if (context.server) return stripped
        const policy = `<meta http-equiv="Content-Security-Policy" content="${appContentSecurityPolicy(env)}" />`
        return stripped.replace(/(<meta charset="UTF-8" \/>\r?\n)/, `$1    ${policy}\n`)
      },
    },
  }
}

// The sample data and what answers it: only the sample build may hold these files
export const isDemoFile = (id: string): boolean => /[\\/]src[\\/]platform[\\/]app[\\/]native[\\/]demo[\\/]|[\\/]miniapp[\\/]e2e[\\/]/.test(id)

// The sample build: these modules of src/platform/app give way to their namesakes in native/demo (signed in as a sample
// person, the API answered in the page). Nothing outside native/demo names the folder.
const DEMO_STAND_INS = /(?:^|\/)(?:Gate|launchData|native|signIn|storage|useAuth)$/
function demoModules(): Plugin {
  const appDir = platformDir('app')
  return {
    name: 'rizqim-demo-modules',
    enforce: 'pre',
    async resolveId(source, importer, options) {
      if (!DEMO_STAND_INS.test(source) || (importer && isDemoFile(importer))) return null
      const resolved = await this.resolve(source, importer, { ...options, skipSelf: true })
      const name = resolved?.id.startsWith(appDir) ? /^(\w+)\.tsx?$/.exec(resolved.id.slice(appDir.length))?.[1] : undefined
      return name ? this.resolve(`./native/demo/${name}`, `${appDir}index.ts`, { ...options, skipSelf: true }) : resolved
    },
  }
}

// Every other build stops when one of those files gets into it
function noDemo(): Plugin {
  return {
    name: 'rizqim-no-demo',
    apply: 'build',
    load(id) {
      if (isDemoFile(id)) throw new Error(`Build stopped: ${id} belongs to the sample build (VITE_DEMO=true) and must not be in this one`)
      return null
    },
  }
}

const miniappFile = (path: string): string => fileURLToPath(new URL(`./${path}`, import.meta.url))

// The agents' app. The shared pieces it takes (dock, map, keyboard) ask the customers' stores for the look and the
// language; it has one look and one language, so those modules give way to small ones of its own.
const AGENTS_STAND_INS: Record<string, string> = {
  'src/lib/look.ts': 'src/agents/shell/look.ts',
  'src/store/languageStore.ts': 'src/agents/shell/language.ts',
  'src/i18n/extra/orders.ts': 'src/agents/shell/mapTexts.ts',
}
// The customers' session, their stores and their API: never a part of it
const CUSTOMERS_SESSION = /[\\/]src[\\/](?:services[\\/]|lib[\\/](?:session|userStorage|launch|launchStart|leaveAccount)\.ts|store[\\/]|platform[\\/]telegram[\\/](?:storage|useAuth|signIn|routes))/
const isAgentsFile = (id: string): boolean => /[\\/]src[\\/]agents[\\/]/.test(id)

function agentsApp(): Plugin {
  const standIns = new Map(Object.entries(AGENTS_STAND_INS).map(([from, to]) => [miniappFile(from), miniappFile(to)]))
  // Every address of the app that is not a file is its one page (docker/nginx.conf does the same)
  const onePage = (middlewares: { use(handler: (request: { url?: string }, response: unknown, next: () => void) => void): unknown }) => {
    middlewares.use((request, _response, next) => {
      const path = request.url?.split('?')[0] ?? ''
      if (/^\/agents(?:\/|$)/.test(path) && !/\.\w+$/.test(path) && !/^\/agents\/@/.test(path)) request.url = '/agents/agents.html'
      next()
    })
  }
  return {
    name: 'rizqim-agents',
    enforce: 'pre',
    async resolveId(source, importer, options) {
      if (!importer || isAgentsFile(importer)) return null
      const resolved = await this.resolve(source, importer, { ...options, skipSelf: true })
      return (resolved && standIns.get(resolved.id)) ?? resolved
    },
    load(id) {
      if (this.environment.config.command === 'build' && CUSTOMERS_SESSION.test(id)) throw new Error(`Build stopped: ${id} belongs to the customers' app and must not be in the agents'`)
      return null
    },
    configureServer: (server) => onePage(server.middlewares),
    configurePreviewServer: (server) => onePage(server.middlewares),
  }
}

// ...and the customers' builds stop when a file of the agents' app gets into them
function noAgents(): Plugin {
  return {
    name: 'rizqim-no-agents',
    apply: 'build',
    load(id) {
      if (isAgentsFile(id)) throw new Error(`Build stopped: ${id} belongs to the agents' app (vite build --mode agents)`)
      return null
    },
  }
}

// https://vite.dev/config/
export const configFor = (mode: string, env: Record<string, string | undefined> = process.env): UserConfig => ({
  plugins: [react(), ...(isAppMode(mode) ? [appIndexHtml(env)] : []), isAppMode(mode) && isDemo(env) ? demoModules() : noDemo(), isAgentsMode(mode) ? agentsApp() : noAgents()],
  ...(isAgentsMode(mode) ? { base: '/agents/' } : {}),
  resolve: {
    alias: [{ find: /^#platform-impl\//, replacement: platformDir(mode) }],
    // @rizqim/ui and @rizqim/staff (packages/ts/) are linked and compiled as source from outside this folder: their imports
    // of react, react-dom, lucide-react, @tanstack/react-query and the sibling packages must resolve to this app's copies,
    // not to a second React or a second query cache context
    dedupe: ['react', 'react-dom', 'lucide-react', '@tanstack/react-query', '@rizqim/api-client', '@rizqim/ui'],
  },
  build: {
    // The app's test build (the fake native side) and its sample build have folders of their own: dist-app is only ever
    // a release build
    outDir: isAppMode(mode) ? (isFakeNative(env) ? 'dist-app-e2e' : isDemo(env) ? 'dist-app-demo' : 'dist-app') : isAgentsMode(mode) ? 'dist-agents' : 'dist',
    rolldownOptions: {
      ...(isAgentsMode(mode) ? { input: miniappFile('agents.html') } : {}),
      output: {
        // Vendor code in a few stable chunks: they change far less often than the app, so a returning
        // user keeps them cached across releases. Pages are split by route in App.tsx; the map (leaflet)
        // is only imported by the lazily loaded map picker, so its chunk is only fetched together with it.
        codeSplitting: {
          groups: [
            { name: 'leaflet', test: fromPackages('leaflet', 'react-leaflet', '@react-leaflet'), priority: 40 },
            { name: 'react-vendor', test: fromPackages('react', 'react-dom', 'scheduler', 'react-router', 'react-router-dom'), priority: 50 },
            { name: 'query-vendor', test: fromPackages('@tanstack'), priority: 30 },
            { name: 'telegram-vendor', test: fromPackages('@twa-dev'), priority: 30 },
            { name: 'http-vendor', test: fromPackages('axios', 'zustand'), priority: 30 },
            { name: 'icons', test: fromPackages('lucide-react'), priority: 30 },
            // The app: the phone's bridge and the haptics shim that calls it are at the start of every page: one chunk
            ...(isAppMode(mode) ? [{ name: 'native', test: /[\\/]src[\\/](?:platform[\\/]app[\\/]native(?:\.ts$|[\\/](?:capacitor|bridge|links|session)\.ts$)|lib[\\/]telegram\.ts$)/, priority: 20 }] : []),
          ],
        },
      },
    },
  },
  server: {
    allowedHosts: true,
    // The linked @rizqim/ui and @rizqim/staff sources live in packages/ts/, outside this folder
    fs: { allow: ['../..'] },
    proxy: {
      '/api': {
        // P2-31: scripts/e2e-stack.sh runs the backend on another port and points `vite preview` (which uses this proxy) at it
        target: process.env.API_PROXY_TARGET || 'http://127.0.0.1:8000',
        changeOrigin: true,
        secure: false
      }
    }
  }
})

export default defineConfig(({ mode, command, isPreview }) => {
  const env = { ...loadEnv(mode, process.cwd(), 'VITE_'), ...process.env }
  if (command === 'build' && !isPreview) {
    const problems = appBuildProblems(mode, env)
    if (problems.length > 0) throw new Error(`Build stopped:\n  - ${problems.join('\n  - ')}`)
  }
  return configFor(mode, env)
})
