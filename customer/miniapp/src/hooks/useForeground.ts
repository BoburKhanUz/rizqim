import { useEffect, useState } from 'react';
import { platform } from '../platform';

// Whether somebody can see the page now: false while it is hidden or the installed app is in the background.
export function useForeground(): boolean {
  const [inFront, setInFront] = useState(() => !document.hidden);
  useEffect(() => {
    const { onBackground, onForeground } = platform.lifecycle();
    const stops = [onBackground(() => setInFront(false)), onForeground(() => setInFront(true))];
    return () => stops.forEach((stop) => stop());
  }, []);
  return inFront;
}
