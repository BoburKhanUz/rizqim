// GET /app/config: whether customers may sign in with the app at all, whether this version may still order, and the
// addresses of support and the store. Asked with the first number of a sign-in and, once signed in, at every start and
// return; never on a signed-out cold start.
import { create } from 'zustand';
import { siteBaseUrl } from '../../../lib/legalLinks';
import { authClient } from '../../../services/authClient';
import type { UpdateState } from '../../types';
import { sessionBridge } from '../session/bridge';

interface AppConfig {
  known: boolean;
  enabled: boolean;
  release: UpdateState;
  storeUrl: string | null;
  supportUrl: string | null;
}

export const useAppConfig = create<AppConfig>()(() => ({ known: false, enabled: true, release: 'ok', storeUrl: null, supportUrl: null }));

const record = (value: unknown): Record<string, unknown> => (typeof value === 'object' && value !== null ? (value as Record<string, unknown>) : {});
// Opened outside the app: nothing but a web address
const address = (value: unknown): string | null => (typeof value === 'string' && /^https:\/\//.test(value) ? value : null);

let asking: Promise<AppConfig> | null = null;

async function read(): Promise<AppConfig> {
  try {
    const version = await sessionBridge().device().then((device) => device.appVersion, () => null);
    const { data } = await authClient.get<{ data?: unknown }>('/app/config', { headers: version ? { 'X-Rizqim-App-Version': version } : {}, timeout: 10_000 });
    const config = record(data?.data);
    const release = record(config.release);
    const links = record(config.links);
    useAppConfig.setState({
      known: true,
      enabled: config.enabled !== false,
      release: release.state === 'outdated' || release.state === 'update_available' ? release.state : 'ok',
      storeUrl: address(release.url),
      supportUrl: address(links.support),
    });
  } catch {
    // Not answered: what was known stays, and the server refuses at the next step if it must
  }
  return useAppConfig.getState();
}

/** One request at a time; resolves with what is known, also when it was not answered. */
export function loadAppConfig(): Promise<AppConfig> {
  asking ??= read().finally(() => {
    asking = null;
  });
  return asking;
}

/** Support's own address, or the site while it is not known. */
export const supportUrl = (): string => useAppConfig.getState().supportUrl ?? siteBaseUrl();
