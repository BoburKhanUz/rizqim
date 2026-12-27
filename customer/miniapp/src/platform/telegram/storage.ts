// Fills window.Telegram.WebApp from Telegram's launch parameters before anything reads it. (index.html loads
// telegram-web-app.js as a blocking script too; the bundled copy covers the tests and a page where that script did not
// load.) lib/userStorage.ts imports this module first, and every per-user store imports lib/userStorage.ts, so the
// Telegram user is known before any store is created, in the app, the unit tests and the e2e tests alike.
import '@twa-dev/sdk';
import type { StateStorage } from 'zustand/middleware';
import { openedBy } from './launchData';

// Whose storage this page load uses: the Telegram user of this launch's initData
export const launchIdentity = (): string | null => openedBy();

// PlatformAccount.storage: in Telegram the per-user stores live in the device's localStorage under the user's own keys
export const accountStorage = (base: StateStorage): StateStorage => base;
