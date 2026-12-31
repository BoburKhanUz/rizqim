import { useState } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import { ORDERS_KEY } from '../../hooks/useOrders';
import { showAlert } from '../../lib/dialogs';
import { payOrder } from '../../lib/orderPayment';
import { hapticFeedback } from '../../lib/telegram';
import { useOffline } from '../../platform/hooks';
import { useLanguageStore } from '../../store/languageStore';
import type { Order } from '../../types';

export interface Paying {
  /** The order whose payment page is being opened. */
  uuid: string | null;
  /** Nothing can be sent now (the installed app without a connection). */
  off: boolean;
  pay: (order: Order) => void;
}

// Audit au4 F2: paying an online order whose payment page was closed. The link is asked from the server again, which
// refuses it for an order that was paid, cancelled or whose time to pay is over: the list is then loaded again, and
// the button goes with the order's new state (CancelUnpaidOnlineOrdersJob cancels an order left unpaid)
export function usePayOrder(): Paying {
  const t = useLanguageStore((state) => state.t);
  const queryClient = useQueryClient();
  const { offline } = useOffline();
  const [uuid, setUuid] = useState<string | null>(null);
  const pay = async (order: Order) => {
    if (uuid !== null) return;
    hapticFeedback('medium');
    setUuid(order.uuid);
    const result = await payOrder(order.uuid);
    setUuid(null);
    if (result.ok) return;
    hapticFeedback('error');
    if (result.stale) void queryClient.invalidateQueries({ queryKey: ORDERS_KEY });
    void showAlert(t(result.messageKey));
  };
  return { uuid, off: offline, pay: (order) => void pay(order) };
}
