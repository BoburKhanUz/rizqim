import { defineConfig, mergeConfig } from 'vitest/config'
import { configFor } from './vite.config.ts'

// The unit tests run the Telegram build's platform (src/platform/telegram): the Mini App's behaviour is what they hold
export default mergeConfig(
  configFor('test'),
  defineConfig({
    test: {
      environment: 'jsdom',
      // launch.ts first: it chooses the tests' Telegram account before any app module (and its storage) is loaded
      setupFiles: ['./src/test/launch.ts', './src/test/setup.ts'],
      include: ['src/**/*.test.{ts,tsx}'],
      css: false,
      // Every test starts from clean mocks, spies and fake timers
      restoreMocks: true,
      unstubGlobals: true,
      unstubEnvs: true,
    },
  }),
)
