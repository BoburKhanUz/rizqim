import { useEffect, useRef } from 'react';
import { platform } from '../platform';

// Telegram's own back button leads where the one on top leads: an open sheet first, then the screen under it
const waiting: { press: () => void }[] = [];
let stop: (() => void) | false = false;

export function useBack(press: (() => void) | undefined): void {
  const latest = useRef(press);
  useEffect(() => {
    latest.current = press;
  });
  const active = press !== undefined;
  useEffect(() => {
    if (!active) return;
    const mine = { press: () => latest.current?.() };
    waiting.push(mine);
    if (waiting.length === 1) stop = platform.back(() => waiting.at(-1)?.press());
    return () => {
      waiting.splice(waiting.indexOf(mine), 1);
      if (waiting.length === 0 && stop) stop();
    };
  }, [active]);
}
