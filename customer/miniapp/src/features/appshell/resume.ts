import type { Lifecycle } from '../../platform';

// How long the app was in the background, for what is read again when it comes back (platform/hooks: useResumeRefresh).
export interface ResumeWatch {
  /** `listener` runs when the app comes back after `afterMs()` or longer. Returns the unsubscribe. */
  subscribe(listener: () => void, afterMs: () => number): () => void;
}

export function createResumeWatch(lifecycle: Lifecycle, now: () => number = () => Date.now()): ResumeWatch {
  const listeners = new Set<{ run: () => void; afterMs: () => number }>();
  let leftAt: number | null = null;
  let stop: (() => void) | null = null;

  const leave = () => {
    leftAt ??= now();
  };
  // The page and the shell both say "in front again": the first one counts
  const comeBack = () => {
    if (leftAt === null) return;
    const away = now() - leftAt;
    leftAt = null;
    for (const { run, afterMs } of [...listeners]) if (away >= afterMs()) run();
  };

  return {
    subscribe(run, afterMs) {
      const entry = { run, afterMs };
      listeners.add(entry);
      if (!stop) {
        const offs = [lifecycle.onBackground(leave), lifecycle.onForeground(comeBack), lifecycle.onActivated(comeBack)];
        stop = () => offs.forEach((off) => off());
      }
      return () => {
        listeners.delete(entry);
        if (listeners.size > 0) return;
        stop?.();
        stop = null;
        leftAt = null;
      };
    },
  };
}
