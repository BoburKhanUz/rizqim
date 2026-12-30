import { useCallback, useEffect, useState } from 'react';
import { takePlaced } from '../../features/appshell/scroll';
import { useCartStore } from '../../store/cartStore';

const DOWN = 32; // px of scrolling down, without a turn, before the bar goes
const UP = 12; // ... and up, before it is back
const NEAR = 80; // px from the top or the end of the page: always there

// Whether the cart bar is out of the way: it goes while the customer scrolls down through the dishes it would lie on,
// and is back when they turn, reach the end, or the cart changes. [aside, bring it back]
export function useBarAside(): [boolean, () => void] {
  const [aside, setAside] = useState(false);
  const show = useCallback(() => setAside(false), []);

  useEffect(() => {
    let last = window.scrollY;
    // Where the page last changed direction, or the cart changed: a dish just added keeps the bar in sight a while
    let turn = last;
    const onScroll = () => {
      const y = Math.max(0, window.scrollY);
      if (y === last) return;
      // Back from the cart: the page is put where it was left, nobody scrolled down
      if (takePlaced(y)) {
        last = turn = y;
        setAside(false);
        return;
      }
      if (y > last !== last > turn && last !== turn) turn = last;
      last = y;
      const left = document.documentElement.scrollHeight - window.innerHeight - y;
      if (y < NEAR || left < NEAR || turn - y > UP) setAside(false);
      else if (y - turn > DOWN) setAside(true);
    };
    window.addEventListener('scroll', onScroll, { passive: true });
    const offCart = useCartStore.subscribe(() => {
      last = turn = Math.max(0, window.scrollY);
      setAside(false);
    });
    return () => {
      window.removeEventListener('scroll', onScroll);
      offCart();
    };
  }, []);

  return [aside, show];
}
