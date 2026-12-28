'use client';

import { useEffect } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import { courierCashKeys, createRefreshThrottle, dispatchKeys } from '@rizqim/staff';
import { ORDER_READ_PACING, useLiveOrders } from '../shell/LiveOrders';

// Keeps the couriers page fresh the way the board is: a real-time event asks for one paced read of what is on screen
// (delivery.*, courier.shift_changed, and the order events that move a delivery), and polling is the safety net.
export function useDispatchNews(): void {
  const { subscribe } = useLiveOrders();
  const queryClient = useQueryClient();
  useEffect(() => {
    const throttle = createRefreshThrottle(() => {
      for (const queryKey of [dispatchKeys.all, courierCashKeys.all]) void queryClient.invalidateQueries({ queryKey });
    }, ORDER_READ_PACING);
    const stop = subscribe(() => throttle.request());
    return () => {
      stop();
      throttle.cancel();
    };
  }, [subscribe, queryClient]);
}
