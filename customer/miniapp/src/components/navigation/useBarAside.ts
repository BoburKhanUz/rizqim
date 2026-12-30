import { useCallback, useEffect, useRef, useState } from 'react';

const DOWN = 32; // px of scrolling down, without a turn, before the bar goes
const UP = 12; // ... and up, before it is back
const NEAR = 80; // px from the top or the end of the page: always there

// Whether the cart bar is out of the way: it goes while the customer scrolls down through the dishes it would lie on,
// and is back when they turn, reach the end, or the cart changes (`cart`). [aside, bring it back]
export function useBarAside(cart: string): [boolean, () => void] {
  const [aside, setAside] = useState(false);
  const show = useCallback(() => setAside(false), []);

  // Where the page last changed direction, or the cart changed: a dish just added keeps the bar in sight a while
  const turn = useRef(0);
  useEffect(() => {
    turn.current = window.scrollY;
  }, [cart]);

  useEffect(() => {
    let last = window.scrollY;
    const onScroll = () => {
      const y = Math.max(0, window.scrollY);
      if (y === last) return;
      if (y > last !== last > turn.current && last !== turn.current) turn.current = last;
      last = y;
      const left = document.documentElement.scrollHeight - window.innerHeight - y;
      if (y < NEAR || left < NEAR || turn.current - y > UP) setAside(false);
      else if (y - turn.current > DOWN) setAside(true);
    };
    window.addEventListener('scroll', onScroll, { passive: true });
    return () => window.removeEventListener('scroll', onScroll);
  }, []);

  const [shownCart, setShownCart] = useState(cart);
  if (shownCart !== cart) {
    setShownCart(cart);
    setAside(false);
  }
  return [aside, show];
}
