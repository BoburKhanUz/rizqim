import { useCallback, useEffect } from 'react';
import { useLocation, useNavigate } from 'react-router-dom';

// The screens the cart opens over itself: how to pay, which address, a new or changed address on the map
export type CartStep = 'payment' | 'address' | 'map';

const STEPS: readonly string[] = ['payment', 'address', 'map'] satisfies CartStep[];
const CART = '/cart';

// How many steps were opened one after another since the cart, kept with the history entry (a reload keeps it)
const depthOf = (state: unknown): number => {
  const depth = typeof state === 'object' && state !== null ? (state as { cartDepth?: unknown }).cartDepth : undefined;
  return typeof depth === 'number' ? depth : 0;
};

/**
 * The step is in the address (/cart?step=payment), so every way back works: the arrow, the browser's, Telegram's and the
 * phone's. The cart stays mounted under it and keeps what was chosen. `possible` false (an empty cart): no step.
 */
export function useCartStep(possible: boolean) {
  const { search, state } = useLocation();
  const navigate = useNavigate();
  const params = new URLSearchParams(search);
  const asked = params.get('step');
  const step = possible && asked !== null && STEPS.includes(asked) ? (asked as CartStep) : null;
  const editedId = step === 'map' ? Number(params.get('id')) || null : null;
  const depth = depthOf(state);

  useEffect(() => {
    if (asked !== null && step === null) navigate(CART, { replace: true });
  }, [asked, step, navigate]);

  // Leaving a step gives the cart its place back by itself (features/appshell/scroll.ts)
  useEffect(() => {
    if (step !== null) window.scrollTo({ top: 0, behavior: 'instant' });
  }, [step]);

  const open = useCallback((next: CartStep, id?: number) => {
    navigate(`${CART}?step=${next}${id === undefined ? '' : `&id=${id}`}`, { state: { cartDepth: depth + 1 } });
  }, [navigate, depth]);
  const leave = useCallback((count: number) => {
    if (count > 0) navigate(-count);
    else navigate(CART, { replace: true });
  }, [navigate]);
  // One step back, and all the way to the cart
  const close = useCallback(() => leave(Math.min(depth, 1)), [leave, depth]);
  const closeAll = useCallback(() => leave(depth), [leave, depth]);

  return { step, editedId, open, close, closeAll };
}
