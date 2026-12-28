// What must hold in a finished package, whatever the project files say (scripts/check-manifest.sh reads the package and
// calls this). Every rule here is a line of docs/PHASE9_PLAN.md, 3.2, 3.7 or 6.

// 3.7: what the app asks for
const ASKED = ['android.permission.INTERNET', 'android.permission.POST_NOTIFICATIONS', 'android.permission.ACCESS_COARSE_LOCATION', 'android.permission.ACCESS_FINE_LOCATION']
// Added by Firebase Messaging and androidx.core; granted without a question, no access to anything of the person's
const FROM_LIBRARIES = ['android.permission.ACCESS_NETWORK_STATE', 'android.permission.WAKE_LOCK', 'com.google.android.c2dm.permission.RECEIVE']
// Who may call a library's receiver from outside: Google's services (Firebase), the system itself (androidx.profileinstaller)
const CALLERS = ['com.google.android.c2dm.permission.SEND', 'android.permission.DUMP']

const APP_ID = 'uz.rizqim.app'
export const DEMO_MARK = 'rizqim-namuna-build'

/** The elements of `aapt2 dump xmltree`, with their attributes and children. */
export function readTree(text) {
  const root = { name: '', attributes: {}, children: [], depth: -1 }
  const path = [root]
  for (const line of text.split('\n')) {
    const element = /^(\s*)E: ([\w.-]+)/.exec(line)
    if (element) {
      const node = { name: element[2], attributes: {}, children: [], depth: element[1].length }
      while (path.at(-1).depth >= node.depth) path.pop()
      path.at(-1).children.push(node)
      path.push(node)
      continue
    }
    const attribute = /^\s*A: (?:http:\/\/schemas\.android\.com\/apk\/res\/android:)?([\w.-]+)(?:\(0x[0-9a-f]+\))?=(?:"([^"]*)"|(\S+))/.exec(line)
    if (attribute) path.at(-1).attributes[attribute[1]] = attribute[2] ?? attribute[3]
  }
  return root
}

const find = (node, name) => node.children.flatMap((child) => [...(child.name === name ? [child] : []), ...find(child, name)])

/** The problems of one package; [] when it may leave. `flavor`: 'prod' or 'demo'. */
export function apkProblems({ flavor, manifest, config, indexHtml, assets }) {
  const problems = []
  const must = (holds, problem) => {
    if (!holds) problems.push(problem)
  }
  const demo = flavor === 'demo'
  const tree = readTree(manifest)
  const [root] = find(tree, 'manifest')
  const [app] = find(tree, 'application')
  if (!root || !app) return ['the manifest could not be read']

  const appId = demo ? `${APP_ID}.namuna` : APP_ID
  must(root.attributes.package === appId, `the package is ${root.attributes.package}, not ${appId}`)
  const [sdk] = find(root, 'uses-sdk')
  must(sdk?.attributes.minSdkVersion === '26', `minSdk is ${sdk?.attributes.minSdkVersion}, not 26`)
  must(sdk?.attributes.targetSdkVersion === '36', `targetSdk is ${sdk?.attributes.targetSdkVersion}, not 36`)

  const allowed = new Set([...ASKED, ...FROM_LIBRARIES, `${appId}.DYNAMIC_RECEIVER_NOT_EXPORTED_PERMISSION`])
  const asked = new Set(root.children.filter((node) => /^uses-permission/.test(node.name)).map((node) => node.attributes.name))
  for (const name of asked) must(allowed.has(name), `a permission that is not in the plan: ${name}`)
  for (const name of ASKED) must(asked.has(name), `a permission is missing: ${name}`)

  must(app.attributes.debuggable !== 'true', 'the package is debuggable')
  must(app.attributes.allowBackup === 'false', 'allowBackup is not false')
  must(app.attributes.dataExtractionRules !== undefined, 'dataExtractionRules is missing (Android 12+ copies the data to a new phone)')
  must(app.attributes.fullBackupContent !== undefined, 'fullBackupContent is missing (Android 11 and lower)')
  must(app.attributes.usesCleartextTraffic === 'false', 'usesCleartextTraffic is not false')
  must(app.attributes.networkSecurityConfig !== undefined, 'networkSecurityConfig is missing')

  const main = app.children.find((node) => node.name === 'activity' && node.attributes.name === `${APP_ID}.MainActivity`)
  must(main !== undefined, 'MainActivity is missing')
  must(main?.attributes.screenOrientation === '1', 'MainActivity is not portrait')
  for (const node of app.children) {
    if (node.attributes.exported !== 'true' || node === main) continue
    must(CALLERS.includes(node.attributes.permission), `open to other apps: ${node.attributes.name}`)
  }
  const links = main ? find(main, 'data').map(({ attributes: { scheme, host, pathPrefix } }) => [scheme, host, pathPrefix].filter(Boolean).join('|')) : []
  const expected = demo ? [] : ['rizqim|pay', 'https|links.rizqim.uz|/p/']
  must(links.length === expected.length && expected.every((link) => links.includes(link)), `the links are [${links.join(', ')}], not [${expected.join(', ')}]`)

  const server = config.server ?? {}
  must(server.url === undefined, `server.url is set: the app would load ${server.url} instead of its own code`)
  must(!server.allowNavigation?.length, 'server.allowNavigation is set: other pages could open inside the app')
  must(server.errorPath !== undefined && assets.some(({ name }) => name === server.errorPath), 'server.errorPath names no page of the package (a phone with an old WebView shows a white screen)')
  must((server.androidScheme ?? 'https') === 'https' && (server.hostname ?? 'localhost') === 'localhost', 'the page is not at https://localhost (the server answers no other)')
  must(server.cleartext !== true, 'server.cleartext is on')
  must(config.android?.allowMixedContent !== true, 'allowMixedContent is on')
  must(config.android?.webContentsDebuggingEnabled === false, 'webContentsDebuggingEnabled is not off')
  must(config.loggingBehavior === 'none', 'loggingBehavior is not none: the calls of the page would be in the phone’s log')
  must((config.android?.minWebViewVersion ?? 0) >= 111, 'minWebViewVersion is below 111')

  const holding = (text) => assets.filter((asset) => asset.text?.includes(text)).map(({ name }) => name)
  must(holding('__rizqimNative').length === 0, 'the fake phone of the tests is in the bundle')
  const policy = /<meta http-equiv="Content-Security-Policy" content="([^"]*)"/.exec(indexHtml)?.[1] ?? ''
  const connect = (policy.split(';').find((part) => part.trim().startsWith('connect-src ')) ?? '').trim().split(/\s+/).slice(1)
  const apiUrl = config.plugins?.RizqimSession?.apiUrl
  if (demo) {
    must(holding(DEMO_MARK).length > 0, 'the sample build has no sample data')
    must(connect.join(' ') === "'none'", 'the sample build may reach the network')
    must(apiUrl === undefined, `the sample build knows a server: ${apiUrl}`)
  } else {
    must(holding(DEMO_MARK).length === 0, `SAMPLE DATA IN THE REAL APP: ${holding(DEMO_MARK).join(', ')}`)
    const origin = /^(https:\/\/[^/\s]+)(?:\/\S*)?$/.exec(apiUrl ?? '')?.[1]
    must(origin !== undefined, `the session plugin has no https address of the server (${apiUrl})`)
    must(connect.includes(origin), `the page and the session plugin talk to different servers (${connect.join(' ')} and ${apiUrl})`)
  }
  return problems
}
