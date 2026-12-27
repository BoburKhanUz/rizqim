import { useCourierApp, useOrderDelivery, type StaffOrder } from '@rizqim/staff';

const POLL_MS = 15_000;
// An order has a delivery from the moment it can be given to a courier; a cancelled one may still have its food out
const WITH_DELIVERY: readonly string[] = ['ready', 'courier_assigned', 'on_the_way', 'delivery', 'canceled'];
// Whether the store uses the courier app is asked as somebody who gives orders to couriers: whoever is not one is refused,
// and sees nothing of this
const ASKED_AS = ['orders.assign_courier'] as const;

// Phase 7 (K1): the courier app's delivery of one order; `on` is false in a store without the app
export function useDeliveryOfOrder(order: Pick<StaffOrder, 'uuid' | 'type' | 'status'>) {
  const relevant = order.type === 'delivery' && WITH_DELIVERY.includes(order.status);
  const app = useCourierApp(ASKED_AS, { enabled: relevant });
  const on = relevant && app.on === true;
  const delivery = useOrderDelivery(order.uuid, { enabled: on, refetchInterval: POLL_MS });
  // It could not be delivered: what happens next is decided there, so "delivered" is not the order's next step
  return { on, delivery, failed: on && delivery.data?.state === 'failed' };
}
