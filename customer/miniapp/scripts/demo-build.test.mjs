// The sample build of the installed app (VITE_DEMO=true): a folder of its own, no network, and never part of a release.
import assert from 'node:assert/strict'
import { test } from 'node:test'
import { appBuildProblems, appContentSecurityPolicy, configFor, isDemoFile } from '../vite.config.ts'

const release = { VITE_API_URL: 'https://api.example.uz/api/v1' }
const demo = { VITE_DEMO: 'true' }
const plugins = (mode, env) => configFor(mode, env).plugins.flat().map((plugin) => plugin?.name)

test('the sample build needs no API address and goes to a folder of its own', () => {
  assert.deepEqual(appBuildProblems('app', demo), [])
  assert.equal(configFor('app', demo).build.outDir, 'dist-app-demo')
  assert.equal(configFor('app', release).build.outDir, 'dist-app')
})

test('the sample build is the installed app only, and is never mixed with the test build or a real API address', () => {
  assert.equal(appBuildProblems('production', { ...demo, VITE_API_URL: '/api/v1' }).length, 1)
  assert.equal(appBuildProblems('app', { ...demo, VITE_FAKE_NATIVE: 'true' }).length, 1)
  assert.equal(appBuildProblems('app', { ...demo, ...release }).length, 1)
})

test('the sample build may connect to nothing', () => {
  const policy = appContentSecurityPolicy(demo)
  assert.match(policy, /connect-src 'none'/)
  assert.doesNotMatch(policy, /https?:|wss?:|\*/)
  assert.match(appContentSecurityPolicy(release), /connect-src 'self' https:\/\/api\.example\.uz/)
})

test('only the sample build swaps in the sample modules; every other build refuses their files', () => {
  assert.ok(plugins('app', demo).includes('rizqim-demo-modules'))
  assert.ok(!plugins('app', demo).includes('rizqim-no-demo'))
  for (const [mode, env] of [['app', release], ['production', {}], ['app', { ...release, VITE_FAKE_NATIVE: 'true' }]]) {
    assert.ok(!plugins(mode, env).includes('rizqim-demo-modules'))
    assert.ok(plugins(mode, env).includes('rizqim-no-demo'))
  }
  assert.ok(isDemoFile('/x/customer/miniapp/src/platform/app/native/demo/Gate.tsx'))
  assert.ok(isDemoFile('/x/customer/miniapp/e2e/fakeApi.ts'))
  assert.ok(!isDemoFile('/x/customer/miniapp/src/platform/app/Gate.tsx'))
})
