import { useLayoutEffect } from 'react';

// Stands in for lib/look.ts in the agents' build (vite.config.ts): one look, whoever is signed in, and no customers' store
export type Look = 'shop' | 'staff';

export const useLook = (): Look => 'shop';

export function useAppliedLook(): Look {
  useLayoutEffect(() => {
    document.documentElement.dataset.look = 'shop';
  }, []);
  return 'shop';
}
