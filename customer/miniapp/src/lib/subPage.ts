import { useLayoutEffect } from 'react';
import { create } from 'zustand';

// A tab's page may show a screen of its own over itself (the cart's payment and address, the placed order): the address is
// still the tab's, but the tab bar is not drawn. 'step': there is a way back to the tab, so Telegram's BackButton is shown;
// 'end': the screen has its own ways out.
export type SubPage = 'step' | 'end';

export const useSubPage = create<{ open: SubPage | null }>(() => ({ open: null }));

/** Called by the page that shows such a screen; null: the page itself is on the screen. */
export function useSubPageOpen(open: SubPage | null): void {
  useLayoutEffect(() => {
    useSubPage.setState({ open });
    return () => useSubPage.setState({ open: null });
  }, [open]);
}
