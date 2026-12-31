import type { TranslationKey } from '../../store/languageStore';
import type { orderViewTexts } from '../../i18n/extra/orderView';
import { isMeasuredUnit } from '../../lib/quantity';
import type { Order, OrderStatus } from '../../types';

// What the customer's screens say of an order, worked out of what the server sends (features/orders/*.tsx draw it)

type Text = Parameters<ReturnType<typeof orderViewTexts.use>>[0];

const CLOSED: ReadonlySet<string> = new Set<OrderStatus>(['delivered', 'canceled', 'rejected', 'refunded']);
/** A status this app does not know is an open one: it is said as it came. */
export const isOpenOrder = (order: Pick<Order, 'status'>): boolean => !CLOSED.has(order.status);

/** The restaurant and its branch; '' from an older server, which does not name them. */
export const storeNameOf = (order: Pick<Order, 'store_name' | 'branch_name'>): string =>
  [order.store_name, order.branch_name].filter((name, index, all) => name && all.indexOf(name) === index).join(' · ');

/** How many dishes: pieces are counted, an item sold by weight is one. */
export const dishCount = (order: Pick<Order, 'items'>): number =>
  (order.items ?? []).reduce((sum, item) => sum + (isMeasuredUnit(item.unit) ? 1 : Number(item.quantity) || 0), 0);

export type StepKey = 'taken' | 'cooked' | 'onTheWay' | 'handed';

// The step the order is at; its label is the status itself
const STEP_OF: Partial<Record<OrderStatus, StepKey>> = {
  new: 'taken',
  accepted: 'taken',
  preparing: 'cooked',
  ready: 'cooked',
  courier_assigned: 'onTheWay',
  on_the_way: 'onTheWay',
  delivery: 'onTheWay',
};

export interface OrderSteps {
  steps: readonly StepKey[];
  current: number;
}

/** Null for an order that is closed or at a status this app does not know. */
export function stepsOf(order: Pick<Order, 'status' | 'type'>): OrderSteps | null {
  const at = STEP_OF[order.status];
  if (!at) return null;
  const steps: StepKey[] = order.type === 'delivery' || at === 'onTheWay' ? ['taken', 'cooked', 'onTheWay', 'handed'] : ['taken', 'cooked', 'handed'];
  return { steps, current: steps.indexOf(at) };
}

/** The headline of an open order and what comes next; null: only the status as it came. */
export function headlineOf(order: Pick<Order, 'status' | 'type' | 'pickup_at'>): { title: Text; hint?: Text } | null {
  switch (order.status) {
    case 'new':
      return { title: 'new', hint: 'newHint' };
    case 'accepted':
      // Ordered for a later hour: nothing starts soon
      return order.pickup_at ? { title: 'accepted' } : { title: 'accepted', hint: 'acceptedHint' };
    case 'preparing':
      return { title: 'preparing' };
    case 'ready':
      if (order.type === 'delivery') return { title: 'ready', hint: 'readyHint' };
      return order.type === 'pickup' ? { title: 'readyPickup', hint: 'readyPickupHint' } : { title: 'ready' };
    case 'courier_assigned':
      return { title: 'courierFound', hint: 'courierFoundHint' };
    case 'on_the_way':
    case 'delivery':
      return { title: 'onTheWay', hint: 'onTheWayHint' };
    default:
      return null;
  }
}

export interface OrderMoney {
  /** Owner decision 4: money the restaurant holds (its own account, or its till) comes back from there: never "refunded" before it is. */
  byStore: 'orderRefundByStore' | 'orderRefundByStoreCash' | null;
  /** What became of the money of a paid order that was cancelled or rejected. */
  key: 'orderMoneyIsBack' | 'orderMoneyComesBack' | null;
  /** Parts of it, approved and returned. */
  lines: ReadonlyArray<readonly ['orderRefundApproved' | 'orderRefundReturned', string]>;
  /** What the status alone would say wrongly: a refund still to come, and a pickup nobody "delivered". */
  statusKey: TranslationKey | undefined;
}

export function moneyOf(order: Order): OrderMoney {
  const refundByStore = order.refund != null && !order.refund.returned;
  // Said "returned" only of money that is back: a sum still on its way outweighs what came back already
  const due = Number(order.refund_due ?? 0) > 0 ? order.refund_due : null;
  const back = Number(order.refund_returned ?? 0) > 0 ? order.refund_returned : null;
  const canceled = order.status === 'canceled' || order.status === 'rejected';
  // A paid order that was cancelled or rejected: what happens to the money (cash the till never took is not spoken of)
  const closedPaid = canceled && (order.payment_method !== 'cash' || order.refund?.returned) && !refundByStore;
  const allBack = !due && (back != null || order.payment_status === 'refunded' || order.refund?.returned === true);
  const key =
    (closedPaid || (canceled && back && !refundByStore)) && allBack
      ? 'orderMoneyIsBack'
      : (closedPaid && order.payment_status === 'paid') || (order.status === 'refunded' && due && !refundByStore)
        ? 'orderMoneyComesBack'
        : null;
  // Approved parts: an older server names only their sum
  const partKnown = due != null || back != null;
  const partOf = order.status !== 'refunded' && order.refund_amount ? order.refund_amount : null;
  const lines: OrderMoney['lines'][number][] = [];
  const approved = partKnown ? due : partOf;
  if (partOf && approved) lines.push(['orderRefundApproved', approved]);
  if (partOf && back) lines.push(['orderRefundReturned', back]);
  return {
    byStore: refundByStore ? (order.refund?.refund_by === 'store_cash' ? 'orderRefundByStoreCash' : 'orderRefundByStore') : null,
    key,
    lines,
    statusKey:
      (refundByStore || due) && order.status === 'refunded' ? 'status_refundByStore' : order.status === 'delivered' && order.type !== 'delivery' ? 'status_handedOver' : undefined,
  };
}
