import type { StaffApi } from './client';
import { isStaffApiError, StaffApiError, unwrap } from './errors';
import { IDEMPOTENCY_HEADER, newIdempotencyKey } from './idempotency';
import type { OkData } from './types';

// Wave U-2, a waiter in the browser (partner web `/waiter`): the POS hall orders with a normal staff sign-in, no
// terminal and no PIN (backend/routes/api_pos_hall.php; the role boundary is proven by the backend test
// tests/Feature/Pos/WaiterPanelSessionTest.php). Online only.
//
// What is here: the floor, the menu with its modifiers, the open orders, one order, its bills (read only), opening an
// order, a round, sending to the kitchen, "served", taking an unsent line off, the guests count, asking for the bill.
// What is NOT here, on purpose: payments, closing, refunds, discounts, voids after sending, waivers, moves, merges and
// manager approvals. Payments stay at the till; a branch that needs the rest uses the waiter app.
//
// Every change takes an Idempotency-Key and the order's `version`. The retry rule (pos/apps/waiter/README.md, "Aloqa
// yo'q") lives in posWrite() below, once: when an answer is lost, the same action sent again is the VERY SAME request
// (key, version, body), so the server applies it once whether the first one arrived or not.
//
// Money is the server's decimal strings; nothing here adds prices up.

// --- Types (the generated spec's) -----------------------------------------------------------------------------------

export type PosBootstrap = OkData<'posBootstrap.show'>;
// The spec writes a catalog product as the model AND its POS fields, so its arrays come out as an intersection of two
// array types: `.map`/`.find` would then see the model's elements only. Each element is named here once instead.
type CatalogData = OkData<'posCatalog.index'>;
type CatalogProduct = CatalogData['products'][number];
type CatalogGroup = NonNullable<CatalogProduct['modifier_groups']>[number];
export type PosVariant = NonNullable<CatalogProduct['variants']>[number];
export type PosModifier = NonNullable<CatalogGroup['modifiers']>[number];
export type PosModifierGroup = Omit<CatalogGroup, 'modifiers'> & { modifiers: PosModifier[] };
export type PosProduct = Omit<CatalogProduct, 'variants' | 'modifier_groups'> & { variants: PosVariant[]; modifier_groups: PosModifierGroup[] };
export type PosCatalog = Omit<CatalogData, 'products'> & { products: PosProduct[] };

export type PosFloor = OkData<'posFloor.show'>;
export type PosFloorHall = PosFloor['halls'][number];
export type PosFloorTable = PosFloorHall['tables'][number];
export type PosFloorOrder = PosFloorTable['orders'][number];

// A row of GET /pos/orders (the till's list: every channel)
export type PosOrderRow = OkData<'posOrder.index'>[number];
// One order with its lines and the server's totals
export type PosOrder = OkData<'posOrder.show'>;
export type PosOrderItem = PosOrder['items'][number];
// GET /pos/orders/{uuid}/bills: what the till billed and took, read only for a waiter
export type PosOrderBills = OkData<'posBill.index'>;
export type PosBill = PosOrderBills['bills'][number];

export const POS_KITCHEN_STATUSES = ['pending', 'sent', 'ready', 'served', 'void'] as const;
export type PosKitchenStatus = (typeof POS_KITCHEN_STATUSES)[number];

export type PosChannel = 'pos_hall' | 'pos_takeaway';

// --- Reads ----------------------------------------------------------------------------------------------------------

const branchQuery = (branchId?: number) => (branchId === undefined ? {} : { branch_id: branchId });

// The branch, its settings, the signed-in person (`user.id`, `user.permissions`) and the effective modules
// (`format.modules`). A branch-bound waiter needs no `branchId`; an owner names the branch.
export async function fetchPosBootstrap(api: StaffApi, branchId?: number): Promise<PosBootstrap> {
  return unwrap(await api.client.GET('/v1/pos/bootstrap', { params: { query: branchQuery(branchId) } })).data;
}

// The branch menu on a POS channel: categories, products with variants (unit, step, minimum) and modifier groups, and
// what cannot be sold now (`is_available`, `unavailable_reason`, `availability.batches`). Read again when the
// bootstrap's `menu_version` changes or on the `menu.availability_changed` event.
export async function fetchPosCatalog(api: StaffApi, query: { branchId?: number; channel?: PosChannel } = {}): Promise<PosCatalog> {
  const params = { ...branchQuery(query.branchId), ...(query.channel ? { channel: query.channel } : {}) };
  return unwrap(await api.client.GET('/v1/pos/catalog', { params: { query: params } })).data;
}

export async function fetchPosFloor(api: StaffApi, branchId?: number): Promise<PosFloor> {
  return unwrap(await api.client.GET('/v1/pos/floor', { params: { query: branchQuery(branchId) } })).data;
}

export interface PosOrdersQuery {
  // open (default): everything not closed yet
  scope?: 'open' | 'incoming' | 'closed';
  branchId?: number;
}

export async function fetchPosOrders(api: StaffApi, query: PosOrdersQuery = {}): Promise<PosOrderRow[]> {
  const params = { ...branchQuery(query.branchId), ...(query.scope ? { scope: query.scope } : {}) };
  return unwrap(await api.client.GET('/v1/pos/orders', { params: { query: params } })).data ?? [];
}

// Another branch's or store's order is 404
export async function fetchPosOrder(api: StaffApi, uuid: string): Promise<PosOrder> {
  return unwrap(await api.client.GET('/v1/pos/orders/{uuid}', { params: { path: { uuid } } })).data;
}

// The bill view. A waiter reads it; bills are made, printed and paid at the till.
export async function fetchPosOrderBills(api: StaffApi, uuid: string): Promise<PosOrderBills> {
  return unwrap(await api.client.GET('/v1/pos/orders/{uuid}/bills', { params: { path: { uuid } } })).data;
}

// --- The retry rule -------------------------------------------------------------------------------------------------

// One attempt whose outcome is not known: the request as it was sent.
interface PosAttempt {
  key: string;
  body: unknown;
  orderUuid: string | null;
}

// Per API (so per signed-in session), in memory only: after a page reload the screen reads the order again and the
// person decides from what the server shows.
const ATTEMPTS = new WeakMap<StaffApi, Map<string, PosAttempt>>();
// More than a screen ever holds; the oldest goes first
const MAX_ATTEMPTS = 50;

function attemptsOf(api: StaffApi): Map<string, PosAttempt> {
  let attempts = ATTEMPTS.get(api);
  if (!attempts) {
    attempts = new Map();
    ATTEMPTS.set(api, attempts);
  }
  return attempts;
}

// JSON with the keys in order, so two bodies that mean the same compare equal
function stable(value: unknown): string {
  if (Array.isArray(value)) return `[${value.map(stable).join(',')}]`;
  if (typeof value === 'object' && value !== null) {
    const record = value as Record<string, unknown>;
    return `{${Object.keys(record)
      .filter((key) => record[key] !== undefined)
      .sort()
      .map((key) => `${JSON.stringify(key)}:${stable(record[key])}`)
      .join(',')}}`;
  }
  return JSON.stringify(value) ?? 'null';
}

// What the action is, whatever version the screen holds now: a retry after the order was read again is still the same action
function signatureOf(action: string, orderUuid: string | null, body: object): string {
  const intent: Record<string, unknown> = { ...body };
  delete intent.version;
  return `${action}|${orderUuid ?? ''}|${stable(intent)}`;
}

// Whether the server may have applied the request although no usable answer came back: the request never returned (a
// network failure, a timeout, an aborted request), a gateway or server error, or the key is still being worked on.
// Every other answer (a refusal, a version conflict) is final: the next attempt is a new request.
export function isUnknownPosOutcome(err: unknown): boolean {
  if (!isStaffApiError(err)) return true;
  if (err.status >= 500) return true;
  return err.status === 409 && (err.reason === undefined || err.reason === 'idempotency_conflict');
}

// Actions of an order (or all of them) whose answer was lost and that have not been repeated yet. While one is
// pending the screen should offer "Qayta urinish" with the same input rather than a changed one.
export function hasPendingPosAttempt(api: StaffApi, orderUuid?: string): boolean {
  for (const attempt of attemptsOf(api).values()) {
    if (orderUuid === undefined || attempt.orderUuid === orderUuid) return true;
  }
  return false;
}

// Drops the remembered attempts of an order (or all): when the person leaves the order or discards what they typed, so
// a later, deliberate, identical action is a new request.
export function forgetPosAttempts(api: StaffApi, orderUuid?: string): void {
  const attempts = attemptsOf(api);
  for (const [signature, attempt] of attempts) {
    if (orderUuid === undefined || attempt.orderUuid === orderUuid) attempts.delete(signature);
  }
}

export interface PosWriteOptions {
  // The answer was the stored one of an earlier attempt (header Idempotent-Replayed): the action had already been
  // applied. The order returned is read again, so it is current.
  onReplayed?: () => void;
}

interface PosAnswer {
  data?: unknown;
  error?: unknown;
  response: Response;
}

const REPLAYED_HEADER = 'Idempotent-Replayed';

// Sends one POS change. `send` gets the key and the body to put on the wire: a fresh key with `body`, or, when the same
// action was tried before and its outcome is unknown, that attempt's own key and body (its older version included).
async function posWrite<Body extends object>(
  api: StaffApi,
  action: string,
  orderUuid: string | null,
  body: Body,
  send: (key: string, body: Body) => Promise<PosAnswer>,
  options: PosWriteOptions = {},
): Promise<PosOrder> {
  const attempts = attemptsOf(api);
  const signature = signatureOf(action, orderUuid, body);
  const lost = attempts.get(signature);
  const attempt: PosAttempt = lost ?? { key: newIdempotencyKey(), body, orderUuid };

  const remember = () => {
    attempts.delete(signature);
    attempts.set(signature, attempt);
    if (attempts.size > MAX_ATTEMPTS) attempts.delete(attempts.keys().next().value as string);
  };

  let answer: PosAnswer;
  try {
    answer = await send(attempt.key, attempt.body as Body);
  } catch (err) {
    // No answer at all: the request may or may not have reached the server
    remember();
    throw err;
  }

  if (!answer.response.ok) {
    const error = new StaffApiError(answer.response.status, answer.error);
    if (isUnknownPosOutcome(error)) remember();
    else attempts.delete(signature);
    throw error;
  }

  attempts.delete(signature);
  const order = (answer.data as { data: PosOrder }).data;
  const replayed = answer.response.headers.get(REPLAYED_HEADER) === 'true';
  if (replayed) options.onReplayed?.();
  if (!replayed && lost === undefined) return order;

  // A repeated request: the answer may be the stored one, older than what the screen has seen since
  try {
    return await fetchPosOrder(api, order.uuid);
  } catch {
    return order;
  }
}

const keyHeader = (key: string) => ({ [IDEMPOTENCY_HEADER]: key });

// --- Lines ----------------------------------------------------------------------------------------------------------

export interface PosModifierPick {
  // The modifier's uuid
  id: string;
  // How many times (default 1, at most the modifier's max_quantity)
  quantity?: number;
}

// A line as the waiter enters it. Courses, guest seats and "weight later" are the waiter app's: a line added here goes
// without a course.
export interface PosLineInput {
  // The variant's uuid
  variantId: string;
  // Pieces are whole; kg and litres in the variant's steps, at least its minimum
  quantity: number;
  modifiers?: PosModifierPick[];
  note?: string;
}

// The wire form: a modifier chosen twice is named twice
function wireLine(line: PosLineInput) {
  const modifiers = (line.modifiers ?? []).flatMap((pick) => Array.from({ length: Math.max(1, Math.trunc(pick.quantity ?? 1)) }, () => pick.id)).sort();
  const note = line.note?.trim();
  return {
    variant_id: line.variantId,
    quantity: line.quantity,
    ...(modifiers.length > 0 ? { modifiers } : {}),
    ...(note ? { note } : {}),
  };
}

// --- Changes --------------------------------------------------------------------------------------------------------

export interface OpenPosOrderInput {
  // The table, room or tapchan; a room that already has an open order is 422 `table_occupied`
  tableId: number;
  guestsCount: number;
  // An owner or a store-wide manager names the branch; a branch-bound waiter does not
  branchId?: number;
  note?: string;
}

// POST /pos/orders: a hall order at a place. The order is the waiter's who opened it.
export async function openPosOrder(api: StaffApi, input: OpenPosOrderInput, options?: PosWriteOptions): Promise<PosOrder> {
  const note = input.note?.trim();
  const body = {
    channel: 'pos_hall' as const,
    table_id: input.tableId,
    guests_count: input.guestsCount,
    ...(input.branchId === undefined ? {} : { branch_id: input.branchId }),
    ...(note ? { note } : {}),
  };
  return posWrite(api, 'open', null, body, (key, sent) => api.client.POST('/v1/pos/orders', { params: { header: keyHeader(key) }, body: sent }), options);
}

export interface PosRoundInput {
  version: number;
  lines: PosLineInput[];
  // false (default) "Hozir yuborish": the round goes to the kitchen at once. true "Ushlab turish": the lines wait
  // until they are sent by id (sendPosItems).
  hold?: boolean;
}

// POST /pos/orders/{uuid}/rounds. 422 with `errors` when a line cannot be sold (stop-list, an empty kazan, a wrong
// quantity or modifier choice): the whole round is refused.
export async function addPosRound(api: StaffApi, uuid: string, input: PosRoundInput, options?: PosWriteOptions): Promise<PosOrder> {
  const hold = input.hold === true;
  const body = {
    version: input.version,
    items: input.lines.map(wireLine),
    fire_mode: hold ? ('hold' as const) : ('now' as const),
    send: !hold,
  };
  return posWrite(
    api,
    'rounds',
    uuid,
    body,
    (key, sent) => api.client.POST('/v1/pos/orders/{uuid}/rounds', { params: { path: { uuid }, header: keyHeader(key) }, body: sent }),
    options,
  );
}

// POST /pos/orders/{uuid}/send. Without `itemIds`: every unsent line that is not held. With them: exactly those lines,
// held ones included. 422 `nothing_to_send` when there is nothing new.
export async function sendPosItems(api: StaffApi, uuid: string, input: { version: number; itemIds?: number[] }, options?: PosWriteOptions): Promise<PosOrder> {
  const body = {
    version: input.version,
    ...(input.itemIds && input.itemIds.length > 0 ? { item_ids: [...input.itemIds].sort((a, b) => a - b) } : {}),
  };
  return posWrite(
    api,
    'send',
    uuid,
    body,
    (key, sent) => api.client.POST('/v1/pos/orders/{uuid}/send', { params: { path: { uuid }, header: keyHeader(key) }, body: sent }),
    options,
  );
}

// POST /pos/orders/{uuid}/items/{item}/served: "Berildi". 422 `already_served`, `item_not_ready`.
export async function markPosItemServed(api: StaffApi, uuid: string, input: { version: number; itemId: number }, options?: PosWriteOptions): Promise<PosOrder> {
  return posWrite(
    api,
    `served:${input.itemId}`,
    uuid,
    { version: input.version },
    (key, sent) =>
      api.client.POST('/v1/pos/orders/{uuid}/items/{item}/served', { params: { path: { uuid, item: String(input.itemId) }, header: keyHeader(key) }, body: sent }),
    options,
  );
}

// POST /pos/orders/{uuid}/items/{item}/void for a line that has NOT gone to the kitchen. A sent line needs a manager
// (403 `approval_required`, permission orders.void_item): that is done at the till, there is no function for it here.
export async function removeUnsentPosItem(api: StaffApi, uuid: string, input: { version: number; itemId: number }, options?: PosWriteOptions): Promise<PosOrder> {
  return posWrite(
    api,
    `void:${input.itemId}`,
    uuid,
    { version: input.version },
    (key, sent) =>
      api.client.POST('/v1/pos/orders/{uuid}/items/{item}/void', { params: { path: { uuid, item: String(input.itemId) }, header: keyHeader(key) }, body: sent }),
    options,
  );
}

// POST /pos/orders/{uuid}/guests: the per-guest charges follow on the server
export async function setPosGuests(api: StaffApi, uuid: string, input: { version: number; guestsCount: number }, options?: PosWriteOptions): Promise<PosOrder> {
  return posWrite(
    api,
    'guests',
    uuid,
    { version: input.version, guests_count: input.guestsCount },
    (key, sent) => api.client.POST('/v1/pos/orders/{uuid}/guests', { params: { path: { uuid }, header: keyHeader(key) }, body: sent }),
    options,
  );
}

// POST /pos/orders/{uuid}/request-bill: "Schyot so'rash". The till makes, prints and takes the bill; asking twice
// changes nothing.
export async function requestPosBill(api: StaffApi, uuid: string, input: { version: number }, options?: PosWriteOptions): Promise<PosOrder> {
  return posWrite(
    api,
    'request-bill',
    uuid,
    { version: input.version },
    (key, sent) => api.client.POST('/v1/pos/orders/{uuid}/request-bill', { params: { path: { uuid }, header: keyHeader(key) }, body: sent }),
    options,
  );
}

// --- Reading an order and the floor ----------------------------------------------------------------------------------

// A line the waiter may mark served: the kitchen finished it, or it went to a station without a display (tea, bread)
export const isServablePosItem = (item: Pick<PosOrderItem, 'kitchen_status'>): boolean => item.kitchen_status === 'ready' || item.kitchen_status === 'sent';

// A line that has not gone to the kitchen: it can still be sent or taken off without a manager
export const isUnsentPosItem = (item: Pick<PosOrderItem, 'kitchen_status' | 'sent_at'>): boolean => item.kitchen_status === 'pending' && item.sent_at === null;

// The waiter rule (POS_SPEC 11): a waiter changes their own orders and those nobody has yet; another waiter's order
// is read only in the browser (the server answers 403 `approval_required`, a manager's approval is given at the till
// or in the app). Owners, managers and cashiers are not bound by it.
export function canEditPosOrder(order: { waiter: { id: number } | null }, user: { id: number; role: string }): boolean {
  if (user.role !== 'waiter') return true;
  return order.waiter === null || order.waiter.id === user.id;
}

export interface PosFloorPlace {
  hall: Pick<PosFloorHall, 'id' | 'name'>;
  table: PosFloorTable;
}

export interface PosFloorTabs {
  // Places with an order of this waiter
  mine: PosFloorPlace[];
  // Every place of the open halls, in the server's order
  all: PosFloorPlace[];
  // Places a new order can be opened at
  free: PosFloorPlace[];
}

// The three tabs of "Mening stollarim"
export function posFloorTabs(floor: PosFloor, userId: number): PosFloorTabs {
  const all: PosFloorPlace[] = floor.halls.flatMap((hall) => hall.tables.map((table) => ({ hall: { id: hall.id, name: hall.name }, table })));
  return {
    all,
    mine: all.filter(({ table }) => table.orders.some((order) => order.waiter?.id === userId)),
    free: all.filter(({ table }) => table.orders.length === 0 && table.status === 'free'),
  };
}

// --- Checking a line before it is sent (the server checks again) -----------------------------------------------------

const QUANTITY_SCALE = 1000;
const thousandths = (value: number | string | null | undefined): number => Math.round(Number(value ?? 0) * QUANTITY_SCALE);

export type PosQuantityProblem = 'not_positive' | 'not_whole' | 'below_minimum' | 'off_step';

// The step and the least quantity of a variant, as the server reads them (pieces: 1 and 1; kg and litres: the
// variant's own step, 0.1 when none, and its minimum, the step when none)
export function posQuantityRule(variant: Pick<PosVariant, 'unit' | 'quantity_step' | 'min_quantity'>): { measured: boolean; step: number; minimum: number } {
  if (variant.unit === 'piece') return { measured: false, step: 1, minimum: 1 };
  const step = thousandths(variant.quantity_step) > 0 ? thousandths(variant.quantity_step) : 100;
  const minimum = thousandths(variant.min_quantity) > 0 ? thousandths(variant.min_quantity) : step;
  return { measured: true, step: step / QUANTITY_SCALE, minimum: minimum / QUANTITY_SCALE };
}

export function checkPosQuantity(variant: Pick<PosVariant, 'unit' | 'quantity_step' | 'min_quantity'>, quantity: number): PosQuantityProblem | null {
  if (!Number.isFinite(quantity) || quantity <= 0) return 'not_positive';
  const rule = posQuantityRule(variant);
  if (!rule.measured) return Number.isInteger(quantity) ? null : 'not_whole';
  const amount = thousandths(quantity);
  if (amount < thousandths(rule.minimum)) return 'below_minimum';
  return amount % thousandths(rule.step) === 0 ? null : 'off_step';
}

export type PosModifierProblem = 'required' | 'too_few' | 'too_many' | 'unavailable' | 'over_quantity';

type GroupRule = Pick<PosModifierGroup, 'id' | 'min_select' | 'max_select' | 'is_required'> & {
  modifiers: Pick<PosModifier, 'uuid' | 'max_quantity' | 'is_available'>[];
};

// The least and the most that may be chosen from a group (a required group takes at least one)
export function posModifierBounds(group: Pick<PosModifierGroup, 'min_select' | 'max_select' | 'is_required'>): { min: number; max: number | null } {
  return { min: group.is_required ? Math.max(group.min_select, 1) : group.min_select, max: group.max_select };
}

// The first thing wrong with the choices of one group, null when it may be sent
export function checkPosModifierGroup(group: GroupRule, picks: readonly PosModifierPick[]): PosModifierProblem | null {
  const { min, max } = posModifierBounds(group);
  let count = 0;
  for (const modifier of group.modifiers) {
    const chosen = picks.filter((pick) => pick.id.toLowerCase() === modifier.uuid.toLowerCase()).reduce((sum, pick) => sum + Math.max(1, Math.trunc(pick.quantity ?? 1)), 0);
    if (chosen === 0) continue;
    if (!modifier.is_available) return 'unavailable';
    if (chosen > Math.max(1, modifier.max_quantity)) return 'over_quantity';
    count += chosen;
  }
  if (count < min) return min === 1 ? 'required' : 'too_few';
  if (max !== null && count > max) return 'too_many';
  return null;
}

// Whether a line of this product may go into a round: the dish and the variant are sold now, the quantity fits the
// variant and every modifier group has what it needs
export function canAddPosLine(product: Pick<PosProduct, 'is_available'> & { modifier_groups: GroupRule[] }, variant: PosVariant, quantity: number, picks: readonly PosModifierPick[] = []): boolean {
  if (!product.is_available || !variant.is_available) return false;
  if (checkPosQuantity(variant, quantity) !== null) return false;
  return product.modifier_groups.every((group) => checkPosModifierGroup(group, picks) === null);
}

// --- What went wrong, in words ---------------------------------------------------------------------------------------

export type PosProblemKind =
  // No answer: "Aloqa yo'q". The same action again is the same request, nothing is applied twice.
  | 'network'
  // 409: the order changed elsewhere; it was read again, the person looks and repeats
  | 'version_conflict'
  // 409: the change touches a bill that is being paid or is paid: the cashier returns the payment first
  | 'paid_bill_affected'
  // 403: a manager must approve (another waiter's order, a void after sending); done at the till or in the app
  | 'approval_required'
  // 403: the branch's format has this switched off
  | 'module_disabled'
  // 401: the session is over
  | 'signed_out'
  // 403 without a reason: no right to do this
  | 'forbidden'
  // 404: the order (or the line) is gone or belongs to another branch
  | 'not_found'
  // 422 and the other refusals: the server's own message says what
  | 'refused'
  // 5xx
  | 'server';

export interface PosProblem {
  kind: PosProblemKind;
  // The order and the floor should be read again before the person goes on (the hooks do it)
  reload: boolean;
  // Sending the same action again repeats the same request
  retrySame: boolean;
  // `data.reason` of a domain refusal, when there is one
  reason: string | undefined;
  // Plain Uzbek (Latin): the server's own message for a refusal that carries one, else the text of the kind
  message: string;
}

export const POS_PROBLEM_TEXT: Record<PosProblemKind, string> = {
  network: "Aloqa yo'q. Qayta urinib ko'ring: amal ikki marta bajarilmaydi.",
  version_conflict: "Buyurtma boshqa joyda o'zgardi. Yangilandi: tekshirib, qayta urinib ko'ring.",
  paid_bill_affected: "Bu schyot bo'yicha to'lov olingan. Kassirga ayting: u avval to'lovni qaytaradi.",
  approval_required: "Bu amal uchun menejer tasdig'i kerak. Kassirga yoki menejerga ayting.",
  module_disabled: "Bu imkoniyat filialda o'chirilgan.",
  signed_out: 'Kirish vaqti tugadi. Qaytadan kiring.',
  forbidden: "Sizda bu amal uchun ruxsat yo'q.",
  not_found: 'Buyurtma topilmadi yoki yopilgan.',
  refused: 'Amal bajarilmadi.',
  server: "Serverda xatolik. Birozdan so'ng qayta urinib ko'ring: amal ikki marta bajarilmaydi.",
};

const OTHER_WAITER_TEXT = "Bu buyurtma boshqa ofitsiantniki: uni faqat ko'rish mumkin. O'zgartirish uchun menejerga ayting.";

function kindOf(err: unknown): PosProblemKind {
  if (!isStaffApiError(err)) return 'network';
  if (err.status >= 500) return 'server';
  if (err.status === 401) return 'signed_out';
  if (err.status === 404) return 'not_found';
  if (err.status === 409 && err.reason === 'version_conflict') return 'version_conflict';
  if (err.status === 409 && err.reason === 'paid_bill_affected') return 'paid_bill_affected';
  if (err.status === 403 && (err.reason?.startsWith('approval_') || err.reason === 'approver_not_allowed')) return 'approval_required';
  if (err.status === 403 && err.reason === 'module_disabled') return 'module_disabled';
  if (err.status === 403) return 'forbidden';
  return 'refused';
}

// A failed read or change of this file, sorted for the screen
export function posProblemOf(err: unknown): PosProblem {
  const kind = kindOf(err);
  const reason = isStaffApiError(err) ? err.reason : undefined;
  let message = POS_PROBLEM_TEXT[kind];
  if (kind === 'refused' && isStaffApiError(err)) {
    // A 422 names the line: "'Osh' hozir sotilmaydi"
    const first = Object.values(err.errors ?? {})[0];
    const field = Array.isArray(first) ? first[0] : first;
    if (typeof field === 'string' && field.trim() !== '') message = field;
    else if (err.hasServerMessage) message = err.message;
  }
  if (kind === 'approval_required' && isStaffApiError(err) && permissionOf(err) === 'orders.manage') message = OTHER_WAITER_TEXT;
  return {
    kind,
    reload: kind === 'version_conflict' || kind === 'paid_bill_affected' || kind === 'not_found' || kind === 'approval_required',
    retrySame: isUnknownPosOutcome(err),
    reason,
    message,
  };
}

function permissionOf(err: StaffApiError): string | undefined {
  const body = err.body as { data?: { permission?: unknown } } | null;
  return typeof body?.data?.permission === 'string' ? body.data.permission : undefined;
}
