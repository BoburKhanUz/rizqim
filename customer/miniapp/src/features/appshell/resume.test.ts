import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createResumeWatch } from './resume';

const MINUTE = 60_000;

describe('createResumeWatch', () => {
  let leave: () => void;
  let comeBack: () => void;
  const lifecycle = {
    onActivated: (listener: () => void) => { activated = listener; return () => {}; },
    onBackground: (listener: () => void) => { leave = listener; return () => {}; },
    onForeground: (listener: () => void) => { comeBack = listener; return () => {}; },
  };
  let activated: () => void;

  beforeEach(() => {
    vi.useFakeTimers();
    vi.setSystemTime(new Date('2026-12-27T10:00:00Z'));
  });
  afterEach(() => vi.useRealTimers());

  it('tells each listener only when the app was away as long as it asked for', () => {
    const watch = createResumeWatch(lifecycle);
    const always = vi.fn();
    const later = vi.fn();
    watch.subscribe(always, () => 0);
    watch.subscribe(later, () => 5 * MINUTE);

    leave();
    vi.advanceTimersByTime(4 * MINUTE);
    comeBack();
    expect(always).toHaveBeenCalledTimes(1);
    expect(later).not.toHaveBeenCalled();

    leave();
    vi.advanceTimersByTime(6 * MINUTE);
    comeBack();
    expect(always).toHaveBeenCalledTimes(2);
    expect(later).toHaveBeenCalledTimes(1);
  });

  it('counts one return once, however many signals the phone sends', () => {
    const watch = createResumeWatch(lifecycle);
    const always = vi.fn();
    watch.subscribe(always, () => 0);
    leave();
    vi.advanceTimersByTime(MINUTE);
    leave(); // the second signal of the same leaving does not restart the clock
    vi.advanceTimersByTime(MINUTE);
    activated();
    comeBack();
    expect(always).toHaveBeenCalledTimes(1);
  });

  it('is not a return when the app never left (the first start)', () => {
    const watch = createResumeWatch(lifecycle);
    const always = vi.fn();
    watch.subscribe(always, () => 0);
    activated();
    comeBack();
    expect(always).not.toHaveBeenCalled();
  });
});
