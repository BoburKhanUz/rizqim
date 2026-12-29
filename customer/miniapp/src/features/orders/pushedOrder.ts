import { useEffect } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import { useNavigate } from 'react-router-dom';
import { create } from 'zustand';
import { ORDERS_KEY } from '../../hooks/useOrders';
import { isSending } from '../../lib/checkoutAttempt';
import { platform } from '../../platform';

// The installed app: a tapped notification about an order opens that order (docs/PUSH.md, 5). Here it is only remembered and
// /orders opened; pages/Orders.tsx shows it once it is in the person's own list. In Telegram there is no push to hear.

const UUID = /^[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}$/i;

/** Any app on the phone can hand over a "tapped notification": null for all but the exact form of an order's. */
export function orderOfPush(data: Record<string, string>): string | null {
  return data.type === 'order_updates' && UUID.test(data.order_uuid ?? '') ? data.order_uuid.toLowerCase() : null;
}

export interface OrderWish {
  uuid: string;
  /** When it was tapped (epoch ms): a list read before it may not hold the order yet. */
  at: number;
}

export const usePushedOrderStore = create<{ wish: OrderWish | null }>(() => ({ wish: null }));

export const forgetPushedOrder = (wish: OrderWish): void =>
  usePushedOrderStore.setState((state) => (state.wish === wish ? { wish: null } : state));

/** Inside the router (features/appshell/ShellRouting.tsx). */
export function usePushedOrder(): void {
  const navigate = useNavigate();
  const queryClient = useQueryClient();
  useEffect(
    () =>
      platform.push().onOpen((data) => {
        const uuid = orderOfPush(data);
        // Never away from an order that is being sent: its page is the one that tells what became of it
        if (!uuid || isSending()) return;
        usePushedOrderStore.setState({ wish: { uuid, at: Date.now() } });
        void queryClient.invalidateQueries({ queryKey: ORDERS_KEY });
        if (window.location.pathname !== '/orders') navigate('/orders');
      }),
    [navigate, queryClient],
  );
}
