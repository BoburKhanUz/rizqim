import { CASH_PERMISSION, useCourierApp, useMyPermissions, useOrderDelivery, type StaffOrder } from '@rizqim/staff';

const POLL_MS = 15_000;
// An order has a delivery from the moment it can be given to a courier; a cancelled one may still have its food out
const WITH_DELIVERY: readonly string[] = ['ready', 'courier_assigned', 'on_the_way', 'delivery', 'canceled'];
const NOTHING: readonly string[] = [];

// Phase 7 (K1): the courier app's delivery of one order; `on` is false in a store without the app and for somebody it does not
// concern. The person's permissions decide what is asked when they are known; they are read only in a store with the app, so
// one without it is asked one question, as before (useCourierApp).
export function useDeliveryOfOrder(order: Pick<StaffOrder, 'uuid' | 'type' | 'status'>) {
  const relevant = order.type === 'delivery' && WITH_DELIVERY.includes(order.status);
  const known = useMyPermissions({ enabled: false }).data?.permissions;
  // K2: the couriers' list, asked where nothing is known about the person, also says whether their cash is kept. Whoever may see
  // that is asked for the same way, by the one question as before.
  const tells = known?.includes(CASH_PERMISSION) && known.includes('orders.assign_courier');
  const app = useCourierApp(tells ? null : (known ?? null), { enabled: relevant });
  const on = relevant && app.on === true;
  const permissions: readonly string[] | undefined = useMyPermissions({ enabled: on }).data?.permissions;
  // The deliveries are read with orders.assign_courier; somebody may cancel orders without it
  const sees = on && (permissions === undefined || permissions.includes('orders.assign_courier'));
  const delivery = useOrderDelivery(order.uuid, { enabled: sees, refetchInterval: POLL_MS, orderOver: order.status === 'canceled' });
  // `failed`: it could not be delivered; what happens next is decided there, so "delivered" is not the order's next step
  return { on, sees, permissions: permissions ?? NOTHING, delivery, failed: sees && delivery.data?.state === 'failed' };
}
