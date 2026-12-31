import { useEffect, useRef, type RefObject } from 'react';

/** Whether the page is still on the screen, for what comes back from the server after it was left. */
export function useIsOpen(): RefObject<boolean> {
  const open = useRef(false);
  useEffect(() => {
    open.current = true;
    return () => {
      open.current = false;
    };
  }, []);
  return open;
}
