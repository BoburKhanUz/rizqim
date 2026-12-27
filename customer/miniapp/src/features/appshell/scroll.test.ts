import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createScrollMemory, createScrollRestorer, scrollTarget } from './scroll';

const loc = (pathname: string, key: string, state: unknown = null) => ({ pathname, key, state });

describe('scrollTarget', () => {
  const memory = createScrollMemory();
  beforeEach(() => {
    memory.clear();
    memory.save(loc('/stores', 'k1'), 1240);
    memory.save(loc('/', 'k0'), 300);
  });

  it.each([
    ['back to the list: where it was left', loc('/store/a', 'k2'), loc('/stores', 'k1'), 'POP', 1240],
    ['back to a page nobody scrolled', loc('/store/a', 'k2'), loc('/orders', 'k9'), 'POP', 0],
    ['a new page starts at the top', loc('/stores', 'k1'), loc('/store/a', 'k2'), 'PUSH', 0],
    ['a page that takes the place of another too', loc('/cart', 'k1'), loc('/success', 'k2'), 'REPLACE', 0],
    ['the same list opened anew starts at the top', loc('/store/a', 'k2'), loc('/stores', 'k5'), 'PUSH', 0],
    ['a tab opened from the bar: where the tab was left', loc('/orders', 'k3'), loc('/', 'k6', { tab: true }), 'PUSH', 300],
    ['a tab opened for the first time', loc('/', 'k0'), loc('/profile', 'k7', { tab: true }), 'PUSH', 0],
    ['the same page with other parameters stays where it is', loc('/store/a', 'k2'), loc('/store/a', 'k8'), 'REPLACE', null],
  ] as const)('%s', (_name, from, to, action, expected) => {
    expect(scrollTarget(memory, from, to, action)).toBe(expected);
  });

  it('keeps a bounded number of places: the oldest go first', () => {
    for (let i = 0; i < 200; i++) memory.save(loc(`/store/${i}`, `s${i}`), i + 1);
    expect(memory.size()).toBeLessThanOrEqual(60);
    expect(memory.ofEntry('k1')).toBeUndefined();
    expect(memory.ofEntry('s199')).toBe(200);
  });
});

describe('createScrollRestorer', () => {
  let height: number;
  let grow: (() => void) | null;
  let scrollTo: ReturnType<typeof vi.fn<(y: number) => void>>;
  const view = () => ({
    scrollTo,
    reach: () => height,
    onGrow: (listener: () => void) => {
      grow = listener;
      return () => { grow = null; };
    },
    onUserInput: (listener: () => void) => {
      user = listener;
      return () => { user = null; };
    },
  });
  let user: (() => void) | null;

  beforeEach(() => {
    vi.useFakeTimers();
    height = 0;
    grow = null;
    user = null;
    scrollTo = vi.fn<(y: number) => void>();
  });
  afterEach(() => vi.useRealTimers());

  it('goes there at once when the page is already long enough', () => {
    height = 2000;
    const restorer = createScrollRestorer(view());
    restorer.go(1240);
    expect(scrollTo.mock.calls).toEqual([[1240]]);
    expect(grow).toBeNull();
    expect(restorer.pending()).toBeNull();
  });

  it('waits for the content of a page that is still loading, then goes once', () => {
    const restorer = createScrollRestorer(view());
    restorer.go(1240);
    expect(restorer.pending()).toBe(1240);
    height = 800;
    grow?.();
    expect(scrollTo).not.toHaveBeenCalledWith(1240);
    height = 1300;
    grow?.();
    expect(scrollTo).toHaveBeenLastCalledWith(1240);
    expect(grow).toBeNull();
    expect(restorer.pending()).toBeNull();
  });

  it('never pulls the page away from a person who started to scroll', () => {
    const restorer = createScrollRestorer(view());
    restorer.go(1240);
    user?.();
    height = 5000;
    grow?.();
    expect(scrollTo).not.toHaveBeenCalledWith(1240);
    expect(restorer.pending()).toBeNull();
  });

  it('gives up after a while', () => {
    const restorer = createScrollRestorer(view());
    restorer.go(1240);
    vi.advanceTimersByTime(10_000);
    expect(grow).toBeNull();
    expect(restorer.pending()).toBeNull();
  });

  it('a new page drops the place the last one was waiting for', () => {
    const restorer = createScrollRestorer(view());
    restorer.go(1240);
    restorer.go(0);
    expect(scrollTo).toHaveBeenLastCalledWith(0);
    expect(grow).toBeNull();
  });
});
