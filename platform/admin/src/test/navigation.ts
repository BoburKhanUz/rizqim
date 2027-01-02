import { useSyncExternalStore } from 'react';

// Next renders again when the address is changed by history.pushState; so does this:
//   vi.mock('next/navigation', () => import('@/test/navigation'));
const listeners = new Set<() => void>();
for (const name of ['pushState', 'replaceState'] as const) {
  const original = window.history[name].bind(window.history);
  window.history[name] = (...args: Parameters<History['pushState']>) => {
    original(...args);
    listeners.forEach((listener) => listener());
  };
}
window.addEventListener('popstate', () => listeners.forEach((listener) => listener()));

export const useSearchParams = () =>
  new URLSearchParams(
    useSyncExternalStore(
      (listener) => (listeners.add(listener), () => listeners.delete(listener)),
      () => window.location.search,
    ),
  );
