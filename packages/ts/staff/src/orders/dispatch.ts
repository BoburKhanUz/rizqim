import type { Delivery, DeliveryDecisionKind, DeliveryState } from '../api/dispatch';
import { getApiErrorStatus, isStaffApiError } from '../api/errors';
import { normalizePaymentMethod } from '../i18n/messages';
import { isPosChannel, type OrderAction } from './status';

// Phase 7 (K1): deliveries as DATA the staff screens read. The server is the authority on what may be done with a delivery
// (docs/PHASE7_PLAN.md 5.2); this only decides which buttons are offered and in what order things are listed.

// Phones and panels list what needs somebody first
export const DELIVERY_STATES: readonly DeliveryState[] = ['failed', 'released', 'offered', 'accepted', 'picked_up', 'at_customer', 'delivered', 'canceled'];
// What the list of GET /dispatch/deliveries without a state holds
export const OPEN_DELIVERY_STATES: readonly DeliveryState[] = ['failed', 'released', 'offered', 'accepted', 'picked_up', 'at_customer'];

const ON_THE_WAY: readonly DeliveryState[] = ['picked_up', 'at_customer'];
const BEFORE_PICKUP: readonly DeliveryState[] = ['offered', 'accepted'];

// A delivery with what the `held` list says about it: the food is still a courier's until the staff say they have it
export interface DeliveryRow extends Delivery {
  held: boolean;
}

// The food left the store, was not delivered, and nobody at the store has said it is back. Of a delivered order too (K2): another
// courier is out with food that was not the one the customer got (`handover` names them)
export const foodToReturn = (row: DeliveryRow): boolean =>
  row.state === 'delivered' ? row.held : row.state === 'canceled' ? row.held || row.flags.return_pending : row.state === 'failed' && (row.held || row.times.returned_at === null);

// The courier says the food is back (or the staff did, or that it is lost): the server refuses `retry`
export const foodIsBack = (delivery: Pick<Delivery, 'times'>): boolean => delivery.times.returned_at !== null;

// The order is still open, and its food is off the courier's hands (lost, or back at the store): the next one starts from the store
export const foodIsNext = (row: DeliveryRow): boolean => row.state === 'failed' && foodIsBack(row) && !row.held;

// Whom the list of couriers leaves out when somebody else is to take the order: the one who has it, unless they are sent for the
// next food (K2: a store may have one courier)
export const courierNotOffered = (row: DeliveryRow): number | null => (foodIsNext(row) ? null : (row.courier?.id ?? null));

// A delivery that goes nowhere, and somebody has to see to before the rest if food of it is out
const needsAttention = (row: DeliveryRow): boolean => row.state === 'canceled' || row.state === 'failed' || row.state === 'delivered';

// GET /dispatch/deliveries?held=1 and the list on screen as one: held food first, each delivery once and as the newer of the
// two answers has it. `held` answers every held delivery, on the way or not, so only the ones that go nowhere come first
// (the oldest at the top); the rest keep the server's order.
export function mergeDeliveries(held: readonly Delivery[], listed: readonly Delivery[], state: DeliveryState | null = null): DeliveryRow[] {
  const heldIds = new Set(held.map((delivery) => delivery.uuid));
  const rows = new Map<string, DeliveryRow>();
  for (const delivery of [...listed, ...held]) {
    if (state !== null && delivery.state !== state) continue;
    const known = rows.get(delivery.uuid);
    if (!known || delivery.version > known.version) rows.set(delivery.uuid, { ...delivery, held: heldIds.has(delivery.uuid) });
  }
  const all = [...rows.values()];
  const first = all.filter((row) => needsAttention(row) && foodToReturn(row)).sort((a, b) => (sinceOf(a) < sinceOf(b) ? -1 : 1));
  const firstIds = new Set(first.map((row) => row.uuid));
  return [...first, ...all.filter((row) => !firstIds.has(row.uuid)).sort((a, b) => rank(a) - rank(b))];
}

const sinceOf = (row: DeliveryRow): string => row.fail?.failed_at ?? row.times.ended_at ?? row.times.assigned_at ?? '';
// Failed ones and those without a courier wait for the staff; the sort is stable, the rest stay as they came
const rank = (row: DeliveryRow): number => (row.state === 'failed' ? 0 : row.state === 'released' ? 1 : 2);

const DECISION_PERMISSION: Record<DeliveryDecisionKind, string> = {
  reassign: 'orders.assign_courier',
  pickup: 'orders.assign_courier',
  release: 'orders.assign_courier',
  confirm: 'orders.assign_courier',
  returned: 'orders.assign_courier',
  // Besides orders.assign_courier, which the route asks of everybody
  lost: 'courier_cash.manage',
  retry: 'orders.assign_courier',
  cancel: 'orders.cancel',
};

// `lost`: whether food that is out can also be called lost (the server refuses it while it keeps no courier's cash, and when
// no courier holds the food). `again`: whether an order whose food is off the courier's hands may go out again
function decisionsIn(row: DeliveryRow, lost: boolean, again: boolean): DeliveryDecisionKind[] {
  const missing = lost && row.held ? (['lost'] as const) : [];
  if (BEFORE_PICKUP.includes(row.state)) return ['reassign', 'pickup', 'release'];
  if (ON_THE_WAY.includes(row.state)) return ['reassign', 'confirm'];
  if (row.state === 'released') return ['reassign'];
  if (row.state === 'failed') {
    const back = foodToReturn(row) ? (['returned', ...missing] as const) : [];
    // Once the food is back `retry` is refused (409 already_returned): the order goes out again from the store, or is cancelled
    return foodIsBack(row) ? [...back, ...(again && foodIsNext(row) ? (['reassign'] as const) : []), 'cancel'] : ['retry', 'reassign', ...back, 'confirm', 'cancel'];
  }
  return foodToReturn(row) ? ['returned', ...missing] : [];
}

// The decisions a person with `permissions` may take on the delivery, the likeliest first, the way out last. `viewerId`: the
// signed-in person; when the delivery is their own and the customer has a code, only the code closes it (409
// `confirmation_required`), however much they may do otherwise. `cashKept` (K2, hooks useCashKept): offer `lost` too.
// `sendAgain`: offer another courier, or the same one, for an order whose food was lost or came back.
export function getDeliveryDecisions(row: DeliveryRow, permissions: readonly string[], viewerId: number | null = null, { cashKept = false, sendAgain = cashKept }: { cashKept?: boolean; sendAgain?: boolean } = {}): DeliveryDecisionKind[] {
  const needsCode = row.confirmation === 'code' && viewerId !== null && row.courier?.id === viewerId;
  const lost = cashKept && permissions.includes('orders.assign_courier');
  return decisionsIn(row, lost, sendAgain).filter((kind) => permissions.includes(DECISION_PERMISSION[kind]) && !(kind === 'confirm' && needsCode));
}

// The decision a screen draws as the main one: only where the delivery waits for the staff. While a courier is at work
// nothing has to be pressed, and closing an order without the code is never the thing to reach for.
export const mainDecision = (row: DeliveryRow, decisions: readonly DeliveryDecisionKind[]): DeliveryDecisionKind | null => {
  const [first] = decisions;
  return first && first !== 'cancel' && first !== 'confirm' && (row.state === 'failed' || row.state === 'released' || row.state === 'canceled' || row.state === 'delivered') ? first : null;
};

// What is worth a second look on a delivery, by the names of the words that say it (i18n/dispatch.ts)
export type DeliveryWarning = 'heldSaysBack' | 'heldFood' | 'foodBack' | 'foodLost' | 'handoverPending' | 'unpaidOnline' | 'codeLocked' | 'farFromDropoff' | 'disputed';

export function deliveryWarnings(row: DeliveryRow): DeliveryWarning[] {
  const list: DeliveryWarning[] = [];
  if (row.state === 'failed' || row.state === 'canceled' || row.state === 'delivered') {
    if (foodToReturn(row)) list.push(foodIsBack(row) ? 'heldSaysBack' : 'heldFood');
    else if (row.state === 'failed') list.push(row.food_lost_at ? 'foodLost' : 'foodBack');
  }
  if (row.flags.handover_pending) list.push('handoverPending');
  if (row.flags.unpaid_online) list.push('unpaidOnline');
  if (row.code_attempts_left === 0 && ON_THE_WAY.includes(row.state)) list.push('codeLocked');
  if (row.flags.far_from_dropoff) list.push('farFromDropoff');
  if (row.flags.disputed) list.push('disputed');
  return list;
}

// How the customer pays or paid, as the words about their money tell it apart
export type PaidWith = 'cash' | 'keshbek' | 'online';
export function paidWith(method: string | null): PaidWith {
  const id = normalizePaymentMethod(method);
  return id === 'cash' || id === 'keshbek' ? id : 'online';
}

type Payment = Pick<Delivery['payment'], 'method' | 'paid' | 'total'>;

// The same from the order itself, for whoever may not read the delivery, or before it is read
export const paymentOfOrder = (order: { payment_method: string | null; payment_status: string | null; total_price: string }): Payment => ({
  method: order.payment_method ?? '',
  paid: order.payment_status === 'paid',
  total: order.total_price,
});

// What becomes of the customer's money when the order is cancelled. Cash paid beforehand is in the store's till, so the store
// gives it back by hand; keshbek returns to the balance by itself. Whose account an online payment went to is not in the
// answer, so `back` says both ways; the order itself names the one that applies after the cancel (`refund_by`).
export type MoneyOnCancel = { kind: 'back' | 'back_by_hand' | 'back_to_balance' | 'not_paid_online' | 'cash_not_taken'; amount: string };

export function moneyOnCancel({ payment: { paid, method, total } }: { payment: Payment }): MoneyOnCancel {
  const how = paidWith(method);
  const kind = paid ? ({ cash: 'back_by_hand', keshbek: 'back_to_balance', online: 'back' } as const)[how] : how === 'cash' ? 'cash_not_taken' : 'not_paid_online';
  return { kind, amount: total };
}

// --- A refused decision ---------------------------------------------------------------------------------------------

// The refusals that say the screen was out of date: the list is read again and the person is told what changed
const STALE_REASONS = new Set(['version_conflict', 'final_state', 'invalid_state', 'not_failed', 'already_picked_up', 'already_returned', 'already_resolved', 'not_found']);

export const isStaleDecision = (error: unknown): boolean => isStaffApiError(error) && error.reason !== undefined && STALE_REASONS.has(error.reason);

// A failure that does not say whether the decision was carried out: no answer, a server error, or the first request with
// this key still running (a 409 without a reason). Pressing again must send the same key.
export const isUnansweredDecision = (error: unknown): boolean => {
  const status = getApiErrorStatus(error);
  // 501: a route this server does not have yet, which is an answer
  return status === undefined || (status >= 500 && status !== 501) || status === 429 || (status === 409 && isStaffApiError(error) && error.reason === undefined);
};

export type DeliveryChange =
  | { kind: 'gone' }
  | { kind: 'state'; from: DeliveryState; to: DeliveryState }
  | { kind: 'courier'; from: string | null; to: string | null }
  | { kind: 'returned' }
  | { kind: 'lost' }
  | { kind: 'other' };

// What happened to a delivery between the one the person acted on and the one read after the refusal
export function deliveryChanges(before: Delivery, after: Delivery | undefined, serverState?: DeliveryState): DeliveryChange[] {
  if (!after) return serverState && serverState !== before.state ? [{ kind: 'state', from: before.state, to: serverState }] : [{ kind: 'gone' }];
  const changes: DeliveryChange[] = [];
  if (after.state !== before.state) changes.push({ kind: 'state', from: before.state, to: after.state });
  if (after.courier?.id !== before.courier?.id) changes.push({ kind: 'courier', from: before.courier?.name ?? null, to: after.courier?.name ?? null });
  if (!before.food_lost_at && after.food_lost_at) changes.push({ kind: 'lost' });
  else if (before.times.returned_at === null && after.times.returned_at !== null) changes.push({ kind: 'returned' });
  return changes.length > 0 ? changes : [{ kind: 'other' }];
}

// `data.state` of a 409 `version_conflict`
export function conflictState(error: unknown): DeliveryState | undefined {
  if (!isStaffApiError(error) || error.reason !== 'version_conflict') return undefined;
  const state = (error.body as { data?: { state?: unknown } }).data?.state;
  return DELIVERY_STATES.find((known) => known === state);
}

// --- An order somebody is about to cancel ---------------------------------------------------------------------------

const WITH_COURIER = ['courier_assigned', 'on_the_way', 'delivery'];

// Where the food is when an order with a courier is cancelled: `asked` a courier has it assigned but the food is still at the
// store, `holds` the food is with the courier. Null: no courier is concerned. The delivery knows better than the order when
// it is known (an order stays on_the_way while its delivery failed and the food came back).
export function courierOnCancel(order: { status: string; type: string }, delivery?: Delivery): 'asked' | 'holds' | null {
  if (order.type !== 'delivery' || !WITH_COURIER.includes(order.status)) return null;
  if (delivery) {
    if (BEFORE_PICKUP.includes(delivery.state)) return 'asked';
    if (ON_THE_WAY.includes(delivery.state) || delivery.state === 'failed') return foodIsBack(delivery) ? null : 'holds';
  }
  return order.status === 'courier_assigned' ? 'asked' : 'holds';
}

const COURIER_CANCEL: OrderAction = { id: 'cancel', to: 'canceled', needsReason: true, needsCourier: false, via: 'status', destructive: true };

// The staff screens' own actions stop at the hand-over to the courier. In a store that uses the courier app somebody with
// orders.cancel may cancel the order after it too (the courier is told, and brings the food back), after a warning.
export function courierCancelActions(order: { status: string; type: string; channel?: string | null }, permissions: readonly string[], courierApp: boolean): OrderAction[] {
  return courierApp && order.type === 'delivery' && WITH_COURIER.includes(order.status) && permissions.includes('orders.cancel') && !isPosChannel(order.channel) ? [COURIER_CANCEL] : [];
}
