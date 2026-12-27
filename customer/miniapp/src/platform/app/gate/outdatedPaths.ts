import { useSyncExternalStore } from 'react';

// A version too old to order with still follows an order, pays for it and reaches support (plan 5: "outdated")
const OPEN = ['/orders', '/notifications', '/profile', '/complaints', '/success'];

export const mayStayOpen = (path: string): boolean => OPEN.some((open) => path === open || path.startsWith(`${open}/`));

// The gate stands outside the router: it hears of a new address from the browser (WebView 102 and later), else looks
function onPathChange(listener: () => void): () => void {
  const { navigation } = window as unknown as { navigation?: EventTarget };
  if (navigation) {
    navigation.addEventListener('currententrychange', listener);
    return () => navigation.removeEventListener('currententrychange', listener);
  }
  const timer = setInterval(listener, 300);
  return () => clearInterval(timer);
}

export const usePath = (): string => useSyncExternalStore(onPathChange, () => window.location.pathname);
