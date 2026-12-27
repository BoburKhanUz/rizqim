// web/ is assembled for the test's fixture server (the Mini App build itself is reused when HEAD has not changed)
import { execFileSync } from 'node:child_process'
import { SERVER_PORT } from '../../playwright.config.mjs'
import { spikeRoot } from './fakeNative.mjs'

export default function globalSetup() {
  execFileSync(process.execPath, ['scripts/prepare-web.mjs'], {
    cwd: spikeRoot,
    stdio: 'inherit',
    env: { ...process.env, SPIKE_SERVER_URL: `http://127.0.0.1:${SERVER_PORT}` },
  })
}
