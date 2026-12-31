import { describe, expect, it, vi } from 'vitest';
import { createSessionBridge, type SessionPlugin } from './session';

const answer = { status: 200, data: { token: 't' }, message: '', retryAfter: null };

function fakePlugin(overrides: Partial<SessionPlugin> = {}): SessionPlugin {
  return {
    verify: vi.fn(async () => answer),
    selectAccount: vi.fn(async () => answer),
    approval: vi.fn(async () => answer),
    decline: vi.fn(async () => answer),
    claim: vi.fn(async () => answer),
    current: vi.fn(async () => ({ session: null })),
    refresh: vi.fn(async () => ({ state: 'renewed' as const, session: { accessToken: 'a', accessTokenExpiresAt: 'x' } })),
    signOut: vi.fn(async () => ({ told: true })),
    device: vi.fn(async () => ({ sessionDevice: 'u', platform: 'android' as const, appVersion: '1.0.0' })),
    storeGet: vi.fn(async () => ({ value: 'v' })),
    storeSet: vi.fn(async () => {}),
    storeRemove: vi.fn(async () => {}),
    ...overrides,
  };
}

describe('the session bridge over the native plugin', () => {
  it('hands each step to the plugin with its own fields only', async () => {
    const plugin = fakePlugin();
    const bridge = createSessionBridge(plugin);
    const extra = { url: 'https://evil.example', headers: {} };
    await bridge.verify({ phone: '+998901234567', code: '1', ...extra });
    await bridge.selectAccount({ selection_token: 's', ref: 'r', ...extra });
    await bridge.approval({ approval_token: 'a', ...extra });
    await bridge.decline({ approval_token: 'a', ...extra });
    await expect(bridge.claim({ claim_token: 'c', answer: 'mine', ...extra })).resolves.toEqual(answer);
    expect(plugin.verify).toHaveBeenCalledWith({ phone: '+998901234567', code: '1' });
    await bridge.verify({ phone: '+998901234567', code: '1', channel: 'telegram', ...extra });
    expect(plugin.verify).toHaveBeenLastCalledWith({ phone: '+998901234567', code: '1', channel: 'telegram' });
    expect(plugin.selectAccount).toHaveBeenCalledWith({ selection_token: 's', ref: 'r' });
    expect(plugin.approval).toHaveBeenCalledWith({ approval_token: 'a' });
    expect(plugin.decline).toHaveBeenCalledWith({ approval_token: 'a' });
    expect(plugin.claim).toHaveBeenCalledWith({ claim_token: 'c', answer: 'mine' });
  });

  it('unwraps the stored session and the stored values', async () => {
    const held = { accessToken: 'a', accessTokenExpiresAt: 'x' };
    const bridge = createSessionBridge(fakePlugin({ current: async () => ({ session: held }) }));
    await expect(bridge.current()).resolves.toEqual(held);
    await expect(createSessionBridge(fakePlugin()).current()).resolves.toBeNull();
    await expect(bridge.store.get('person')).resolves.toBe('v');
    await bridge.store.set('person', 'x');
    await bridge.store.remove('person');
  });

  it('hands on that a sign-out did not hold', async () => {
    const bridge = createSessionBridge(fakePlugin({ signOut: async () => ({ told: true, held: false }) }));
    await expect(bridge.signOut()).resolves.toEqual({ told: true, held: false });
  });

  it('takes a plugin that failed for "no answer", never for a sign-out', async () => {
    const broken = () => Promise.reject(new Error('session'));
    const bridge = createSessionBridge(fakePlugin({ verify: broken, refresh: broken, signOut: broken }));
    await expect(bridge.verify({ phone: '1', code: '2' })).resolves.toEqual({ status: 0, data: null, message: '', retryAfter: null });
    await expect(bridge.refresh()).resolves.toEqual({ state: 'unavailable', status: 0 });
    await expect(bridge.signOut()).resolves.toEqual({ told: false });
  });
});
