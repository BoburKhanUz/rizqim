import { fetchDeliveries, fetchStaffOrders, IDEMPOTENCY_HEADER, unwrap, type Delivery, type DeliveryAnswer, type OkData, type StaffApi } from '@rizqim/staff';

// The couriers' money, /v1/dispatch/cash* (docs/PHASE7_PLAN.md 5.4), and the two decisions about a delivery that touch it.
// Thin on purpose: @rizqim/staff gets the same calls (src/api/courierCash.ts, row K2-W1), and this file then gives way to them.
// Amounts go and come as decimal strings.

export type CashAccount = OkData<'dispatchCash.index'>[number];
export type CashEntry = OkData<'dispatchCash.entries'>['entries'][number];
export type CashReceived = OkData<'dispatchCash.receive'>;
export type CashPaidOut = OkData<'dispatchCash.payout'>;
export type CashBalance = OkData<'dispatchCash.nonCash'>;

// Every write needs a key: the same one when the same confirmation is sent again
const to = (courierId: number, key: string) => ({ path: { courier_id: String(courierId) }, header: { 'Idempotency-Key': key } });
const note = (text: string) => (text === '' ? {} : { note: text });

export async function fetchCashAccounts(api: StaffApi): Promise<CashAccount[]> {
  return unwrap(await api.client.GET('/v1/dispatch/cash')).data;
}

export async function fetchCashEntries(api: StaffApi, courierId: number, cursor: string | null): Promise<{ entries: CashEntry[]; nextCursor: string | null }> {
  const { entries, next_cursor } = unwrap(
    await api.client.GET('/v1/dispatch/cash/{courier_id}/entries', { params: { path: { courier_id: String(courierId) }, query: cursor ? { cursor } : {} } }),
  ).data;
  return { entries, nextCursor: next_cursor };
}

export async function receiveCash(api: StaffApi, courierId: number, amount: string, text: string, key: string): Promise<CashReceived> {
  return unwrap(await api.client.POST('/v1/dispatch/cash/{courier_id}/receive', { params: to(courierId, key), body: { counted_amount: amount, ...note(text) } })).data;
}

export async function payOutCash(api: StaffApi, courierId: number, amount: string, text: string, key: string): Promise<CashPaidOut> {
  return unwrap(await api.client.POST('/v1/dispatch/cash/{courier_id}/payout', { params: to(courierId, key), body: { amount, ...note(text) } })).data;
}

export async function writeOffShortage(api: StaffApi, courierId: number, amount: string, reason: string, key: string): Promise<CashBalance> {
  return unwrap(await api.client.POST('/v1/dispatch/cash/{courier_id}/shortage', { params: to(courierId, key), body: { amount, reason } })).data;
}

export async function markNonCash(api: StaffApi, courierId: number, orderUuid: string, text: string, key: string): Promise<CashBalance> {
  return unwrap(await api.client.POST('/v1/dispatch/cash/{courier_id}/non-cash', { params: to(courierId, key), body: { order_uuid: orderUuid, note: text } })).data;
}

// The store puts a sum on the courier's account by hand: the opposite of a write-off. `orderUuid`: the order it is about, charged
// once (409 `already_charged`). By hand until the generated client knows the route (K2-S0b).
export async function chargeCourier(api: StaffApi, courierId: number, charge: { amount: string; reason: string; orderUuid: string | null }, key: string): Promise<CashBalance> {
  const post = api.client.POST as unknown as (path: string, init: { body: unknown; headers: Record<string, string> }) => Promise<{ data?: { data: CashBalance }; error?: unknown; response: Response }>;
  const body = { amount: charge.amount, reason: charge.reason, ...(charge.orderUuid === null ? {} : { order_uuid: charge.orderUuid }) };
  return unwrap(await post(`/v1/dispatch/cash/${courierId}/charge`, { body, headers: { [IDEMPOTENCY_HEADER]: key } })).data;
}

// null: the store's limit again
export async function setCourierLimit(api: StaffApi, courierId: number, limit: string | null, key: string): Promise<{ limit: string }> {
  return unwrap(await api.client.PUT('/v1/dispatch/cash/{courier_id}/limit', { params: to(courierId, key), body: { cash_limit: limit } })).data;
}

// An entry names its order by the code alone, while non-cash wants the order's uuid: it is looked up among the store's orders
export async function findOrderUuid(api: StaffApi, orderCode: string): Promise<string | null> {
  const { orders } = await fetchStaffOrders(api, { q: orderCode });
  return orders.find((order) => order.short_code === orderCode)?.uuid ?? null;
}

type Version = Pick<Delivery, 'uuid' | 'version'>;

// The food leaves although the courier has not paid in for it (courier_cash.manage)
export async function pickupOverLimit(api: StaffApi, delivery: Version, key: string): Promise<DeliveryAnswer> {
  const params = { path: { uuid: delivery.uuid }, header: { 'Idempotency-Key': key } };
  return unwrap(await api.client.POST('/v1/dispatch/deliveries/{uuid}/pickup', { params, body: { override_limit: true, version: delivery.version } })).data;
}

// The food will not come back: what it was to bring in cash is the courier's debt (courier_cash.manage, the note is required)
export async function foodLost(api: StaffApi, delivery: Version, text: string, key: string): Promise<DeliveryAnswer> {
  const params = { path: { uuid: delivery.uuid }, header: { 'Idempotency-Key': key } };
  return unwrap(await api.client.POST('/v1/dispatch/deliveries/{uuid}/returned', { params, body: { result: 'lost', note: text, version: delivery.version } })).data;
}

// How a delivery stands now, final or not
export async function fetchDeliveryOf(api: StaffApi, orderUuid: string): Promise<Delivery | undefined> {
  const { deliveries } = await fetchDeliveries(api, { order_uuid: orderUuid });
  return deliveries.find((one) => one.order_uuid === orderUuid);
}
