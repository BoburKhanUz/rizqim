import type { Dish, Place, Work } from '../api';

// A place being written down, as the phone holds it. Pure: what is stored and sent is decided here, drafts/store.ts does it.

export interface Point {
  lat: number;
  lng: number;
  /** Where the phone itself was; missing when it did not say. */
  seen_lat?: number | null;
  seen_lng?: number | null;
  /** How exactly the phone knew it, in metres. */
  seen_accuracy_m?: number | null;
}

export interface Fields {
  name: string;
  kind: string | null;
  point: Point | null;
  address: string;
  district_id: number | null;
  owner_name: string;
  /** As the server keeps it: "+998901234567", or the digits typed so far behind +998. */
  owner_phone: string;
  tin: string;
  menu: Dish[];
  work: Work | null;
}

export type FieldName = keyof Fields;

export interface Draft {
  uuid: string;
  /** null: the server does not know the place yet. */
  version: number | null;
  fields: Fields;
  /** What was changed here and is not on the server yet: the number of the change. */
  dirty: Partial<Record<FieldName, number>>;
  /** What the server would not take: not sent again until it is changed. */
  held: Partial<Record<FieldName, number>>;
  /** Why it would not, in words. */
  why?: Partial<Record<FieldName, string>>;
  /** The last of the changes' numbers. */
  stamp: number;
  /** The place as the server last told it. */
  place: Place | null;
  /** A dish on its sheet, not saved into the menu yet. */
  dish?: DishInput;
  /** The code: whose phone it went to, when, from when another may be asked for, and what is typed of it. */
  asked?: { phone: string; at: number; again: number; code: string };
  /** "Tekshirishga yuborish" was pressed: the Idempotency-Key of it. */
  submit?: string;
  /** The staff's number it said is an agent's: only the sending tells. */
  notStaff?: string;
  /** What the server said no with, in words. */
  refused?: string;
  made: number;
}

export interface DishInput {
  /** null: a new one. */
  key: string | null;
  name: string;
  price: string;
  category_id: number | null;
}

const EMPTY: Fields = { name: '', kind: null, point: null, address: '', district_id: null, owner_name: '', owner_phone: '', tin: '', menu: [], work: null };

export const NAME_MAX = 120;

export const newDraft = (uuid: string, name: string, at = Date.now()): Draft =>
  change({ uuid, version: null, fields: EMPTY, dirty: {}, held: {}, stamp: 0, place: null, made: at }, { name });

const fieldsOf = (place: Place): Fields => ({
  name: place.name,
  kind: place.kind,
  point: place.lat !== null && place.lng !== null ? { lat: place.lat, lng: place.lng } : null,
  address: place.address ?? '',
  district_id: place.district?.id ?? null,
  owner_name: place.owner_name ?? '',
  owner_phone: place.owner_phone ?? '',
  tin: place.tin ?? '',
  menu: place.menu,
  work: place.work,
});

export const draftOf = (place: Place, at = Date.now()): Draft => ({
  uuid: place.uuid,
  version: place.version,
  fields: fieldsOf(place),
  dirty: {},
  held: {},
  stamp: 0,
  place,
  made: at,
});

export function change(draft: Draft, changes: Partial<Fields>): Draft {
  const stamp = draft.stamp + 1;
  const dirty = { ...draft.dirty };
  for (const name of Object.keys(changes) as FieldName[]) dirty[name] = stamp;
  return { ...draft, fields: { ...draft.fields, ...changes }, dirty, stamp, refused: undefined };
}

const plainName = (dish: Dish) => dish.name.trim().toLowerCase();

/** `was`: the menu both phones began with. What was done to a dish here wins; the other dishes are as the other phone left them. */
function joinMenus(was: Dish[], mine: Dish[], theirs: Dish[]): Dish[] {
  const of = (menu: Dish[], dish: Dish) => menu.find(({ key }) => key === dish.key);
  const untouched = (dish: Dish) => {
    const before = of(was, dish);
    return before !== undefined && before.name === dish.name && Number(before.price) === Number(dish.price) && before.category_id === dish.category_id;
  };
  const edited = mine.filter((dish) => !untouched(dish));
  return [
    ...mine.flatMap((dish) => (untouched(dish) ? (of(theirs, dish) ?? []) : dish)),
    ...theirs.filter((dish) => !of(was, dish) && !edited.some((own) => own.key === dish.key || plainName(own) === plainName(dish))),
  ];
}

/** The server's newer state comes in; what was changed here and not sent stays as it is here. */
export function receive(draft: Draft, place: Place, sent: Partial<Record<FieldName, number>> = {}): Draft {
  const theirs = fieldsOf(place);
  const fields = { ...draft.fields };
  const dirty: Draft['dirty'] = {};
  for (const name of Object.keys(theirs) as FieldName[]) {
    const stamp = draft.dirty[name];
    if (stamp !== undefined && stamp !== sent[name]) dirty[name] = stamp;
    else (fields as Record<FieldName, unknown>)[name] = theirs[name];
  }
  // Unless the answer is to a menu of this very phone
  if (dirty.menu !== undefined && sent.menu === undefined) fields.menu = joinMenus(draft.place?.menu ?? [], fields.menu, theirs.menu);
  return { ...draft, version: place.version, place, fields, dirty };
}

export const isPhone = (phone: string): boolean => /^\+998\d{9}$/.test(phone);
const isTin = (tin: string): boolean => tin === '' || /^\d{9}$/.test(tin);

// Half a phone number or half a TIN is kept here and not sent: the server takes whole ones
function ready(name: FieldName, fields: Fields): boolean {
  if (name === 'name') return fields.name.trim() !== '';
  if (name === 'kind') return fields.kind !== null;
  if (name === 'owner_phone') return isPhone(fields.owner_phone);
  if (name === 'tin') return isTin(fields.tin);
  return true;
}

/** The owner's yes: it was given for one phone number, and ends with it. */
export const isAgreed = ({ place, fields }: Draft): boolean => Boolean(place?.consent.given_at && place.owner_phone) && place?.owner_phone === fields.owner_phone;

const orNull = (text: string): string | null => text.trim() || null;

function asSent(name: FieldName, fields: Fields): unknown {
  if (name === 'name') return fields.name.trim().slice(0, NAME_MAX);
  if (name === 'address' || name === 'owner_name' || name === 'owner_phone' || name === 'tin') return orNull(fields[name]);
  return fields[name];
}

export interface Parcel {
  body: Record<string, unknown>;
  sent: Partial<Record<FieldName, number>>;
}

/** What goes to the server now; null: nothing. */
export function toSend(draft: Draft): Parcel | null {
  const { fields } = draft;
  if (draft.version === null && !(ready('name', fields) && ready('kind', fields))) return null;
  const body: Record<string, unknown> = { version: draft.version };
  const sent: Parcel['sent'] = {};
  for (const [name, stamp] of Object.entries(draft.dirty) as [FieldName, number][]) {
    if (draft.held[name] === stamp || !ready(name, fields)) continue;
    body[name] = asSent(name, fields);
    sent[name] = stamp;
  }
  return Object.keys(sent).length > 0 ? { body, sent } : null;
}

/** The server found something wrong in these: kept here, not sent again as they are. `say` words the paths it named. */
export function hold(draft: Draft, sent: Parcel['sent'], wrong: string[], say: (paths: string[]) => string): Draft {
  const held = { ...draft.held };
  const why = { ...draft.why };
  const of = (name: FieldName) => wrong.filter((path) => path.split('.')[0] === name);
  const all = Object.entries(sent) as [FieldName, number][];
  const blamed = all.filter(([name]) => of(name).length > 0);
  for (const [name, stamp] of blamed.length > 0 ? blamed : all) {
    held[name] = stamp;
    why[name] = say(blamed.length > 0 ? of(name) : [name]);
  }
  return { ...draft, held, why, refused: say(wrong) };
}

/** What is typed and not on the server: the step to go to, and why. null: nothing. */
export function stuck(draft: Draft): { step: 1 | 2 | 3 | 4; why: string } | null {
  const names = Object.keys(draft.dirty) as FieldName[];
  if (names.length === 0) return null;
  return { step: Math.min(...names.map((name) => STEP_OF_FIELD[name])) as 1 | 2 | 3 | 4, why: names.map((name) => draft.why?.[name]).filter(Boolean).join(' ') };
}

/** Everything typed is on the server (or there is nothing the server would take). */
export const isSent = (draft: Draft): boolean => toSend(draft) === null;

export type MissingKey = 'name' | 'kind' | 'point' | 'address' | 'district' | 'photo' | 'phone' | 'consent' | 'dishes' | 'dish_price' | 'dish_category' | 'way' | 'delivery' | 'hours' | 'staff' | 'staff_phone' | 'tin';

export const STEP_OF: Record<MissingKey, 1 | 2 | 3 | 4> = {
  name: 1, kind: 1, point: 1, address: 1, district: 1, photo: 1,
  phone: 2, consent: 2,
  dishes: 3, dish_price: 3, dish_category: 3,
  way: 4, delivery: 4, hours: 4, staff: 4, staff_phone: 4, tin: 4,
};

const STEP_OF_FIELD: Record<FieldName, 1 | 2 | 3 | 4> = { name: 1, kind: 1, point: 1, address: 1, district_id: 1, owner_name: 1, owner_phone: 2, menu: 3, work: 4, tin: 4 };

/** What the office would send the place back for, counted here: the same list as the server's, and it works without internet. */
export function missingIn(draft: Draft, { minDishes, photo }: { minDishes: number | null; photo: boolean }): MissingKey[] {
  const { fields, place } = draft;
  const { menu, work } = fields;
  const staff = work?.staff;
  const without: Partial<Record<MissingKey, boolean>> = {
    name: fields.name.trim() === '',
    kind: fields.kind === null,
    point: fields.point === null,
    address: fields.address.trim() === '',
    district: fields.district_id === null,
    photo: !photo && !place?.photo_at,
    consent: !isAgreed(draft),
    dishes: menu.length < (minDishes ?? 1),
    dish_price: menu.some((dish) => dish.price === null),
    dish_category: menu.some((dish) => dish.category_id === null),
    way: !work?.delivery && !work?.pickup,
    // A 0 somebody has typed is free; an empty one is nobody's answer
    delivery: work?.delivery === true && work.delivery_fee === null,
    hours: !work?.open || !work.close,
    staff: !staff || (!staff.self && (!staff.name?.trim() || !isPhone(staff.phone ?? ''))),
    staff_phone: staff?.self === false && staff.phone !== null && staff.phone === draft.notStaff,
    tin: !isTin(fields.tin),
  };
  return (Object.keys(without) as MissingKey[]).filter((key) => without[key]);
}

/** The first step with something left to do: where "Davom ettirish" goes. */
export function nextStep(draft: Draft, rule: { minDishes: number | null; photo: boolean }): 1 | 2 | 3 | 4 {
  const steps = missingIn(draft, rule).map((key) => STEP_OF[key]);
  return steps.length > 0 ? (Math.min(...steps) as 1 | 2 | 3 | 4) : 4;
}
