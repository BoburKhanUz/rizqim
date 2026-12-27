import { useEffect } from 'react';
import { useQuery } from '@tanstack/react-query';
import { isAwaitingOnlinePayment } from '../lib/orderPayment';
import { platform } from '../platform';
import type { Order } from '../types';
import { fetchActiveOrders, fetchOrdersPage, ORDERS_KEY } from './useOrders';

/** How often an order that waits for its payment is read (as the orders page does; changed by the tests only). */
export const placedOrderWaits = { poll: 10_000 };

async function readOrder(uuid: string): Promise<Order | null> {
  const isIt = (order: Order) => order.uuid === uuid;
  return (await fetchActiveOrders()).orders.find(isIt) ?? (await fetchOrdersPage(null)).orders.find(isIt) ?? null;
}

// The order just placed, as the server has it. Read again on every way back to this page: the host's own signal, the
// page's visibility, and (installed app) the closed payment tab and rizqim://pay, which mark everything read as stale
export function usePlacedOrder(uuid: string): Order | null {
  const { data, refetch } = useQuery({
    queryKey: [...ORDERS_KEY, 'placed', uuid],
    queryFn: () => readOrder(uuid),
    staleTime: 0,
    retry: false,
    // The provider tells the server a little after the person is back
    refetchInterval: ({ state }) => (state.data && !isAwaitingOnlinePayment(state.data) ? false : placedOrderWaits.poll),
  });
  useEffect(() => {
    // A read begun before the way back may still say "not paid": always a new one
    const read = () => void refetch();
    const { onActivated, onForeground } = platform.lifecycle();
    const stops = [onActivated(read), onForeground(read)];
    return () => stops.forEach((stop) => stop());
  }, [refetch]);
  return data ?? null;
}
