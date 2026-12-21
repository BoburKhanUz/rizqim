import { renderHook } from '@testing-library/react';
import { MemoryRouter, useLocation } from 'react-router-dom';
import type { ReactNode } from 'react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { makeStore, makeUser } from '../test/factories';
import { useAuthStore } from '../store/authStore';
import { useSessionStatus } from './session';
import { act } from '@testing-library/react';
import { launchKey, launchStoreUuid, resetLaunchNavigation, storeUuidOfParam, useLaunchNavigation, useLaunchStart } from './launchStart';
import type { UserRole } from '../types';

const UUID = '0b6f1c9e-1a2b-4c3d-8e4f-0123456789ab';
const OTHER = '7c1d2e3f-4a5b-4c6d-9e7f-ba9876543210';

function launch(param: string | undefined, authDate = '1700000000') {
  Object.defineProperty(window, 'Telegram', {
    configurable: true,
    value: { WebApp: { initDataUnsafe: param ? { start_param: param } : {}, initData: `auth_date=${authDate}&start_param=${param ?? ''}&hash=h` } },
  });
}

function run(path = '/', role: UserRole = 'customer', beforeMount?: () => void) {
  useAuthStore.getState().setAuth('t', makeUser({ role, phone: '+998901234567' }), makeStore(), false);
  beforeMount?.();
  const wrapper = ({ children }: { children: ReactNode }) => <MemoryRouter initialEntries={[path]}>{children}</MemoryRouter>;
  return renderHook(() => { useLaunchNavigation(); return useLocation().pathname; }, { wrapper });
}

const savedStorage = Object.getOwnPropertyDescriptor(window, 'sessionStorage');

beforeEach(() => {
  resetLaunchNavigation();
  window.sessionStorage.clear();
  useLaunchStart.getState().setStart(null);
  useSessionStatus.setState({ signingIn: false });
});
afterEach(() => {
  Reflect.deleteProperty(window, 'Telegram');
  if (savedStorage) Object.defineProperty(window, 'sessionStorage', savedStorage);
  vi.restoreAllMocks();
});

describe('launch navigation', () => {
  it('opens the store the server names', () => {
    launch(`c_spring_${1}`);
    useLaunchStart.getState().setStart({ kind: 'campaign', store_uuid: UUID });
    expect(run().result.current).toBe(`/store/${UUID}`);
  });

  it('opens the store of a local s_<uuid> even when the server gave nothing', () => {
    launch(`s_${UUID.toUpperCase()}`);
    expect(run().result.current).toBe(`/store/${UUID}`);
  });

  it('does not navigate when the server answered a start with no store, whatever the local param says', () => {
    launch(`s_${UUID}`);
    useLaunchStart.getState().setStart({ kind: 'store', store_uuid: null });
    expect(run().result.current).toBe('/');
  });

  it('waits while the sign-in is in progress, then follows the server answer', () => {
    launch(`s_${UUID}`);
    useSessionStatus.setState({ signingIn: true });
    const view = run();
    expect(view.result.current).toBe('/');
    act(() => {
      useLaunchStart.getState().setStart({ kind: 'store', store_uuid: null });
      useSessionStatus.setState({ signingIn: false });
    });
    expect(view.result.current).toBe('/');
  });

  it('falls back to the local s_<uuid> after the sign-in when the server sent no start', () => {
    launch(`s_${UUID}`);
    useSessionStatus.setState({ signingIn: true });
    const view = run();
    expect(view.result.current).toBe('/');
    act(() => useSessionStatus.setState({ signingIn: false }));
    expect(view.result.current).toBe(`/store/${UUID}`);
  });

  it('does not jump again after a reload (same launch) nor on Back to "/"', () => {
    launch(`s_${UUID}`);
    const first = run();
    expect(first.result.current).toBe(`/store/${UUID}`);
    first.unmount();
    // a reload remounts the app at "/" with the same initData: the sessionStorage marker (the memory one is gone)
    resetLaunchNavigation();
    expect(run().result.current).toBe('/');
  });

  it('opens a new launch (another auth_date) again', () => {
    launch(`s_${UUID}`, '1');
    run().unmount();
    resetLaunchNavigation();
    launch(`s_${UUID}`, '2');
    expect(run().result.current).toBe(`/store/${UUID}`);
  });

  it.each(['owner', 'manager', 'courier'] as const)('never moves a %s', (role) => {
    launch(`s_${UUID}`);
    useLaunchStart.getState().setStart({ kind: 'store', store_uuid: UUID });
    expect(run('/', role).result.current).not.toContain('/store/');
  });

  it('ignores an invalid uuid, from the server and from the launch', () => {
    launch('s_not-a-uuid');
    useLaunchStart.getState().setStart({ kind: 'store', store_uuid: 'nope' });
    expect(run().result.current).toBe('/');
  });

  it('is safe when an old server sends no start', () => {
    launch(undefined);
    expect(run().result.current).toBe('/');
    useLaunchStart.getState().setStart(undefined as never);
    expect(run().result.current).toBe('/');
  });

  it('keeps the legacy store_<uuid> flow alone', () => {
    launch(`store_${UUID}`);
    expect(run().result.current).toBe('/');
  });

  it('keeps a deep link the user is already on', () => {
    launch(`s_${UUID}`);
    expect(run(`/store/${OTHER}`).result.current).toBe(`/store/${OTHER}`);
  });

  it('still works when sessionStorage throws', () => {
    launch(`s_${UUID}`);
    const deny = () => {
      Object.defineProperty(window, 'sessionStorage', { configurable: true, get: () => { throw new Error('denied'); } });
    };
    expect(run('/', 'customer', deny).result.current).toBe(`/store/${UUID}`);
  });
});

describe('helpers', () => {
  it('reads only s_<uuid>', () => {
    expect(storeUuidOfParam(`s_${UUID}`)).toBe(UUID);
    expect(storeUuidOfParam(`store_${UUID}`)).toBeNull();
    expect(storeUuidOfParam('s_12')).toBeNull();
    expect(launchStoreUuid({ store_uuid: OTHER }, `s_${UUID}`)).toBe(OTHER);
    expect(launchStoreUuid(null, null)).toBeNull();
    expect(launchStoreUuid({ kind: 'store', store_uuid: null }, `s_${UUID}`)).toBeNull();
    expect(launchStoreUuid({ kind: 'store', store_uuid: 'nope' }, `s_${UUID}`)).toBeNull();
  });

  it('keys a launch by its initData', () => {
    expect(launchKey('auth_date=1&x=2', 's_a')).not.toBe(launchKey('auth_date=2&x=2', 's_a'));
    // dev mock mode (no initData): the answered start tells launches apart
    expect(launchKey('', 's_a', 'k1')).not.toBe(launchKey('', 's_a', 'k2'));
  });
});
