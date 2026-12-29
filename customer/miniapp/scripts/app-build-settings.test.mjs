// The installed app's build settings (vite.config.ts): its Content-Security-Policy and what stops a wrong build.
import assert from 'node:assert/strict'
import { test } from 'node:test'
import { appBuildProblems, appContentSecurityPolicy, configFor } from '../vite.config.ts'

const directive = (policy, name) => policy.split('; ').find((part) => part.startsWith(`${name} `))
const release = { VITE_API_URL: 'https://api.example.uz/api/v1' }

test('the socket of the API host is allowed even when no socket host is set', () => {
  const connect = directive(appContentSecurityPolicy(release), 'connect-src')
  assert.match(connect, / https:\/\/api\.example\.uz(?: |$)/)
  assert.match(connect, / wss:\/\/api\.example\.uz(?: |$)/)
})

test('a socket host of its own is allowed with its port and scheme', () => {
  const connect = directive(appContentSecurityPolicy({ ...release, VITE_REVERB_HOST: 'ws.example.uz', VITE_REVERB_PORT: '8443' }), 'connect-src')
  assert.match(connect, / wss:\/\/ws\.example\.uz:8443(?: |$)/)
})

test('the socket on the API host with a port of its own is allowed', () => {
  const connect = directive(appContentSecurityPolicy({ ...release, VITE_REVERB_PORT: '8080', VITE_REVERB_SCHEME: 'http' }), 'connect-src')
  assert.match(connect, / ws:\/\/api\.example\.uz:8080(?: |$)/)
})

test('a tile address with subdomains allows all of them, not only "a"', () => {
  const policy = appContentSecurityPolicy({ ...release, VITE_MAP_TILE_URL: 'https://{s}.tiles.example.org/{z}/{x}/{y}.png' })
  assert.match(directive(policy, 'img-src'), / https:\/\/\*\.tiles\.example\.org(?: |$)/)
  assert.doesNotMatch(policy, /a\.tiles\.example\.org/)
})

test('pictures stored on another host are allowed when the build names it', () => {
  const policy = appContentSecurityPolicy({ ...release, VITE_IMAGE_ORIGINS: 'https://cdn.example.uz, https://media.example.uz/path' })
  assert.match(directive(policy, 'img-src'), / https:\/\/cdn\.example\.uz https:\/\/media\.example\.uz(?: |$)/)
  assert.doesNotMatch(directive(policy, 'connect-src'), /cdn\.example\.uz/)
})

test('a release build of the app needs an absolute https API address', () => {
  assert.deepEqual(appBuildProblems('app', release), [])
  assert.equal(appBuildProblems('app', { VITE_API_URL: '/api/v1' }).length, 1)
  assert.equal(appBuildProblems('app', { VITE_API_URL: 'http://api.example.uz/api/v1' }).length, 1)
  assert.equal(appBuildProblems('app', {}).length, 1)
  assert.equal(appBuildProblems('app', { ...release, VITE_IMAGE_ORIGINS: 'http://cdn.example.uz' }).length, 1)
})

test("a socket key without its host would send the app to the phone's own localhost", () => {
  const problems = appBuildProblems('app', { ...release, VITE_REVERB_APP_KEY: 'any' })
  assert.equal(problems.length, 1)
  assert.match(problems[0], /VITE_REVERB_HOST/)
  assert.deepEqual(appBuildProblems('app', { ...release, VITE_REVERB_APP_KEY: 'any', VITE_REVERB_HOST: 'api.example.uz' }), [])
  // In Telegram an empty host is the page's own domain, which is right there
  assert.deepEqual(appBuildProblems('production', { VITE_API_URL: '/api/v1', VITE_REVERB_APP_KEY: 'any' }), [])
})

test('the Telegram build is never stopped by the app rules, but never takes the fake native side', () => {
  assert.deepEqual(appBuildProblems('production', { VITE_API_URL: '/api/v1' }), [])
  assert.equal(appBuildProblems('production', { VITE_API_URL: '/api/v1', VITE_FAKE_NATIVE: 'true' }).length, 1)
})

test('a build with the fake native side is a test build: its own folder, never dist-app', () => {
  assert.deepEqual(appBuildProblems('app', { VITE_API_URL: 'http://127.0.0.1:5173/api/v1', VITE_FAKE_NATIVE: 'true' }), [])
  assert.equal(configFor('app', { ...release, VITE_FAKE_NATIVE: 'true' }).build.outDir, 'dist-app-e2e')
  assert.equal(configFor('app', release).build.outDir, 'dist-app')
  assert.equal(configFor('production', {}).build.outDir, 'dist')
})
