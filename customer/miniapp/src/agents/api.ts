import { useNet } from './net';

// The agents' API (backend: App\Domain\Agents\Http). The token lives here, in memory only: a new launch signs in anew.

export type Step = 'draft' | 'lead' | 'agreed' | 'in_review' | 'returned' | 'approved' | 'open' | 'released';
export type PhotoKind = 'outside' | 'stand';

export interface Row {
  uuid: string;
  name: string;
  kind: string;
  kind_label: string;
  address: string | null;
  district: { id: number; name: string } | null;
  lat: number | null;
  lng: number | null;
  step: Step;
  step_label: string;
  reserved_until: string | null;
  submitted_at: string | null;
  returned_at: string | null;
  return_reason: string | null;
  updated_at: string;
  /** An application of the site whose owner has been called. */
  contacted?: boolean;
}

export interface Dish {
  key: string;
  name: string;
  price: string | null;
  category_id: number | null;
}

export interface Staff {
  self: boolean;
  name: string | null;
  phone: string | null;
}

export interface Work {
  delivery: boolean;
  pickup: boolean;
  delivery_fee: string | null;
  open: string | null;
  close: string | null;
  staff: Staff | null;
}

export interface TestOrder {
  state: 'none' | 'waiting' | 'passed' | 'not_accepted';
  expires_at: string | null;
  passed_at: string | null;
}

export interface Checks {
  staff_trained: { done: boolean; at: string | null };
  alarm: { done: boolean; staff_name: string | null };
  stand: { done: boolean; at: string | null };
  test_order: TestOrder;
  can_open: boolean;
}

export interface Missing {
  key: string;
  label: string;
}

export interface Place extends Row {
  version: number;
  editable: boolean;
  owner_name: string | null;
  owner_phone: string | null;
  tin: string | null;
  menu: Dish[];
  work: Work | null;
  photo_at: string | null;
  stand_photo_at: string | null;
  consent: { asked_at: string | null; given_at: string | null };
  missing: Missing[];
  checks: Checks | null;
  call_phone: string | null;
  pos_wanted: boolean;
  from_site: boolean;
  due_on: string | null;
  events: { kind: string; label: string; at: string }[];
  /** Of an open place, for the month of today. */
  pay: PayPlace | null;
  created_at: string;
}

export interface PayPlace {
  uuid: string;
  name: string;
  kind: string;
  orders: number;
  /** From the orders alone: the pay for the opening is in `opening.sum`. */
  sum: string;
  opening: {
    state: 'unset' | 'no_contract' | 'counting' | 'earned' | 'missed' | 'office' | 'other_agent';
    counted: number | null;
    need: number | null;
    left_days: number | null;
    sum: string | null;
  };
}

export type DisputeKind = 'orders' | 'opening' | 'other';

export interface Dispute {
  uuid: string;
  kind: DisputeKind;
  kind_label: string;
  place: { uuid: string; name: string } | null;
  month: string;
  text: string | null;
  state: 'open' | 'answered';
  answer: string | null;
  created_at: string;
  answered_at: string | null;
  due_on: string | null;
}

/** One month (YYYY-MM) of the agent's pay. Sums may be below zero; `set` false: the office has not said how much. */
export interface Pay {
  month: string;
  months: string[];
  today: string;
  total: string;
  contract: { kind: 'gpx' | 'yatt'; state: 'ahead' | 'running' | 'ended' | 'cancelled'; starts_on: string; ends_on: string | null } | null;
  opening: { set: boolean; sum_each: string | null; orders: number | null; days: number | null; count: number; sum: string };
  share: { set: boolean; percent: string | null; first_months: number | null; later_percent: string | null; sum: string; places: number };
  floor: { sum: string; filled: string | null; needs: { key: string; label: string; have: number; need: number }[]; month_no: number; months: number } | null;
  corrections: { on: string; amount: string; reason: string; place: { uuid: string; name: string } | null }[];
  /** `tax` and `net` null: a tax there is, of how much the office has not said. `late`: its day is over, the money is not sent. */
  next: { pays_on: string; late: boolean; from: string; to: string; gross: string; tax: string | null; net: string | null } | null;
  /** What the months before left below zero; a `next` beside it has it taken off already. */
  debt: string | null;
  paid: { from: string; to: string; net: string; tax: string; paid_on: string }[];
  places: PayPlace[];
  disputes: Dispute[];
  dispute_days: number | null;
}

export interface Me {
  id: number;
  name: string;
  area: string;
  region: { id: number; name: string } | null;
  district: { id: number; name: string } | null;
  districts: { id: number; name: string }[];
  categories: { id: number; name: string }[];
  kinds: { key: string; label: string }[];
  texts: { min_dishes: number | null; pay_text: string | null; office_contact: string | null };
  commission: { rizqim_courier: string; own_delivery: string; pickup: string };
}

export interface Session {
  token: string | null;
  expires_at: string | null;
  agent: { id: number; name: string; area: string } | null;
  needs_consent: { version: string; text: string } | null;
}

export interface Today {
  date: string;
  go: { place: Row; why: 'approved' | 'returned' | 'lead' | 'draft'; due_on: string | null }[];
  done_today: { uuid: string; name: string; kind: string; label: string; at: string }[];
}

export interface Places {
  places: Row[];
  counts: Record<Step, number>;
  total: number;
  page: number;
  has_more: boolean;
}

export interface Similar {
  name: string;
  address: string | null;
  badge: 'band' | 'ulangan';
  until: string | null;
}

/** The server said no, in words. */
export class Refusal extends Error {
  readonly status: number;
  readonly reason: string;
  readonly data: Record<string, unknown>;

  constructor(status: number, reason: string, message: string, data: Record<string, unknown> = {}) {
    super(message);
    this.name = 'Refusal';
    this.status = status;
    this.reason = reason;
    this.data = data;
  }
}

/** Nothing came back: no internet, or too little of it. */
export class NoAnswer extends Error {
  constructor() {
    super("Internet yo'q");
    this.name = 'NoAnswer';
  }
}

const BASE = `${(import.meta.env.VITE_API_URL || '/api/v1').replace(/\/+$/, '')}/agents`;
const WAIT_MS = 20_000;
const WAIT_PHOTO_MS = 90_000;

let token: string | null = null;
let renew: (() => Promise<boolean>) | null = null;
let isOff: (() => Promise<boolean>) | null = null;

export const setToken = (next: string | null) => {
  token = next;
};
/** Who signs in again when the token has run out (session.ts). */
export const setRenew = (next: () => Promise<boolean>) => {
  renew = next;
};

/** Who finds out whether a 404 is of one thing or of the whole app, switched off (session.ts). */
export const setIsOff = (next: () => Promise<boolean>) => {
  isOff = next;
};

interface Options {
  query?: Record<string, string | number | null | undefined>;
  body?: unknown;
  form?: FormData;
  /** Idempotency-Key: the same press sent again changes nothing. */
  key?: string;
  signal?: AbortSignal;
  /** Part of the sign-in itself: a refused token is not renewed. */
  signingIn?: boolean;
}

async function send(method: string, path: string, { query, body, form, key, signal }: Options): Promise<Response> {
  const search = new URLSearchParams();
  for (const [name, value] of Object.entries(query ?? {})) if (value !== null && value !== undefined && value !== '') search.set(name, String(value));
  const late = new AbortController();
  const timer = setTimeout(() => late.abort(), form ? WAIT_PHOTO_MS : WAIT_MS);
  const gaveUp = () => late.abort();
  signal?.addEventListener('abort', gaveUp);
  try {
    const response = await fetch(`${BASE}${path}${search.size > 0 ? `?${search}` : ''}`, {
      method,
      headers: {
        Accept: 'application/json',
        ...(token ? { Authorization: `Bearer ${token}` } : {}),
        ...(body !== undefined ? { 'Content-Type': 'application/json' } : {}),
        ...(key ? { 'Idempotency-Key': key } : {}),
      },
      body: form ?? (body !== undefined ? JSON.stringify(body) : undefined),
      signal: late.signal,
    });
    useNet.getState().answered();
    return response;
  } catch {
    // Asked no more: the one who asked has moved on, the internet is not to blame
    if (!signal?.aborted) useNet.getState().failed();
    throw new NoAnswer();
  } finally {
    clearTimeout(timer);
    signal?.removeEventListener('abort', gaveUp);
  }
}

async function refusalOf(response: Response): Promise<Refusal> {
  const answer = (await response.json().catch(() => null)) as { message?: string; data?: Record<string, unknown> } | null;
  const reason = typeof answer?.data?.reason === 'string' ? answer.data.reason : '';
  if (reason) return new Refusal(response.status, reason, answer?.message ?? '', answer?.data);
  if (response.status === 429) return new Refusal(429, 'too_often', "Juda ko'p so'rov yuborildi. Bir daqiqadan keyin qayta urinib ko'ring.");
  return new Refusal(response.status, response.status === 404 ? 'not_found' : 'server', "Serverda nosozlik. Birozdan keyin qayta urinib ko'ring.");
}

async function answerTo(method: string, path: string, options: Options): Promise<Response> {
  let response = await send(method, path, options);
  if (response.status === 401 && !options.signingIn && renew && (await renew())) response = await send(method, path, options);
  if (!response.ok) {
    const refusal = await refusalOf(response);
    // Switched off is no "no" to this request: it waits, as without internet
    if (response.status === 404 && !options.signingIn && isOff && (await isOff())) throw new NoAnswer();
    throw refusal;
  }
  return response;
}

export async function call<T>(method: 'GET' | 'POST' | 'PUT', path: string, options: Options = {}): Promise<T> {
  const response = await answerTo(method, path, options);
  const answer = (await response.json().catch(() => null)) as { data?: T } | null;
  // A page of some hotel's wi-fi, not our server
  if (!answer || answer.data === undefined) throw new Refusal(response.status, 'server', "Serverda nosozlik. Birozdan keyin qayta urinib ko'ring.");
  return answer.data;
}

export const picture = async (path: string): Promise<Blob> => (await answerTo('GET', path, {})).blob();

/** What the office's rule needs besides its own sentence: what to do next. */
const NEXT: Record<string, string> = {
  phone_reserved: "Ofisga yozing yoki boshqa joyga o'ting.",
  not_editable: "Joy sahifasida hozirgi holatini ko'ring.",
  not_approved: 'Javob Telegramga keladi.',
  no_dish: "Restoran egasi Hamkor ilovasida taomni sotuvga qo'ysin.",
  not_found: "Ro'yxatni yangilab, qayta oching.",
  not_agent: 'Ilovani botdan qayta oching.',
  already_open: "Joylarim ro'yxatidan oching.",
  already_agreed: 'Davom eting.',
  not_lead: "Ma'lumotini to'ldirib, davom eting.",
};

export function sayRefusal(error: unknown): string {
  if (error instanceof NoAnswer) return "Internet yo'q. Internet kelganda qayta urinib ko'ring.";
  if (error instanceof Refusal) return [error.message, NEXT[error.reason]].filter(Boolean).join(' ');
  return "Nimadir xato ketdi. Qayta urinib ko'ring.";
}

/** The server itself says there is no such place of this agent's, not some proxy on the way. */
export const isGone = (error: unknown): boolean => error instanceof Refusal && error.data.reason === 'not_found';

export const isReason = (error: unknown, ...reasons: string[]): boolean => error instanceof Refusal && reasons.includes(error.reason);
