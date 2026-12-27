import { act, renderHook } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { queryClient } from '../../lib/queryClient';
import { appHooks } from '../../platform/app/appHooks';
import { pressBack, resetBackForTests } from './back';

// The installed app's side of platform/hooks.ts (the unit tests are built for Telegram, where these do nothing)

const setVisibility = (state: 'hidden' | 'visible') => {
  Object.defineProperty(document, 'visibilityState', { configurable: true, get: () => state });
  document.dispatchEvent(new Event('visibilitychange'));
};

beforeEach(() => {
  vi.useFakeTimers();
  resetBackForTests();
});
afterEach(() => {
  vi.useRealTimers();
  vi.restoreAllMocks();
  Reflect.deleteProperty(document, 'visibilityState');
});

describe('useResumeRefresh', () => {
  const away = (minutes: number) => {
    setVisibility('hidden');
    vi.advanceTimersByTime(minutes * 60_000);
    setVisibility('visible');
  };

  it('reads orders at once and the menu only after five minutes', () => {
    const read = vi.spyOn(queryClient, 'invalidateQueries').mockResolvedValue();
    const { unmount } = renderHook(() => {
      appHooks.useResumeRefresh([['orders']]);
      appHooks.useResumeRefresh([['market']], 300_000);
    });
    const keys = () => read.mock.calls.map(([filters]) => filters?.queryKey?.[0]);

    away(4);
    expect(keys()).toEqual(['orders']);
    read.mockClear();
    away(6);
    expect(keys()).toEqual(['orders', 'market']);
    // Coming to the front without having left asks for nothing
    read.mockClear();
    setVisibility('visible');
    expect(keys()).toEqual([]);
    unmount();
    away(6);
    expect(keys()).toEqual([]);
  });
});

describe('useBackLayer', () => {
  it('back closes what is open, with the newest close, and is the page\'s again afterwards', () => {
    const [first, second, toBackground] = [vi.fn(), vi.fn(), vi.fn()];
    const { rerender } = renderHook(({ open, close }) => appHooks.useBackLayer(open, close), { initialProps: { open: true, close: first } });
    rerender({ open: true, close: second });
    pressBack(toBackground);
    expect(first).not.toHaveBeenCalled();
    expect(second).toHaveBeenCalledTimes(1);
    rerender({ open: false, close: second });
    pressBack(toBackground);
    expect(second).toHaveBeenCalledTimes(1);
    expect(toBackground).toHaveBeenCalledTimes(1);
  });
});

describe('useOffline', () => {
  it('follows the connection', () => {
    const online = vi.spyOn(navigator, 'onLine', 'get').mockReturnValue(true);
    const { result } = renderHook(() => appHooks.useOffline());
    expect(result.current.offline).toBe(false);
    act(() => {
      online.mockReturnValue(false);
      window.dispatchEvent(new Event('offline'));
    });
    expect(result.current.offline).toBe(true);
    act(() => {
      online.mockReturnValue(true);
      window.dispatchEvent(new Event('online'));
    });
    expect(result.current.offline).toBe(false);
  });
});
