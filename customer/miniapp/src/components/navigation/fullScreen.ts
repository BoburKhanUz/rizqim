import { useLayoutEffect } from 'react';
import { create } from 'zustand';

// The customer's pages that stand alone, without the tabs (a form, a rating, an order that waits for its payment): the page
// itself says so while it is shown, since an address alone does not tell it (/orders/<uuid> is one or the other).
const useFullScreen = create<{ pages: number }>(() => ({ pages: 0 }));

export function useFullScreenPage(on = true): void {
  useLayoutEffect(() => {
    if (!on) return;
    useFullScreen.setState(({ pages }) => ({ pages: pages + 1 }));
    return () => useFullScreen.setState(({ pages }) => ({ pages: pages - 1 }));
  }, [on]);
}

export const useIsFullScreen = (): boolean => useFullScreen((state) => state.pages > 0);
