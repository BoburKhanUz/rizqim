'use client';

import { useSyncExternalStore } from 'react';

function subscribe(onChange: () => void): () => void {
  window.addEventListener('online', onChange);
  window.addEventListener('offline', onChange);
  return () => {
    window.removeEventListener('online', onChange);
    window.removeEventListener('offline', onChange);
  };
}

// Whether the phone says it has a network. A reachable-server problem shows up as a failed read instead.
export const useOnline = (): boolean => useSyncExternalStore(subscribe, () => navigator.onLine, () => true);
