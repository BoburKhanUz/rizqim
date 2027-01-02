import { create } from 'zustand';
import { newIdempotencyKey } from '../../lib/idempotency';
import { call, isGone, isReason, NoAnswer, Refusal, sayRefusal, type PhotoKind, type Place } from '../api';
import { useNet } from '../net';
import { wrongWords } from '../words';
import { change, draftOf, hold, isSent, newDraft, receive, stuck, toSend, type Draft, type Fields } from './draft';
import { forgetPhoto, forgetPhotos, keepPhoto, keptPhoto, keptPhotoKeys, shrink } from './photos';

// What is typed is on the phone at once (localStorage, 300 ms after the last letter and when the app leaves the screen) and on
// the server as soon as it can be reached.

export interface Photo {
  /** To show it. */
  url: string;
  /** Not on the server yet. */
  waiting: boolean;
  refused?: string;
}

/** late: changed here when the office already had it, the change stayed out. gone: the office gave the place to another agent. */
interface News {
  what: 'late' | 'gone';
  name: string;
}

interface Drafts {
  agent: number | null;
  drafts: Record<string, Draft>;
  photos: Record<string, Photo>;
  /** What the agent has to be told of a place whose draft is no more, by its uuid. */
  news: Record<string, News>;
}

export const useDrafts = create<Drafts>(() => ({ agent: null, drafts: {}, photos: {}, news: {} }));

const WRITE_MS = 300;
const PUSH_MS = 800;
const AGAIN_MS = 30_000;
// A code in an owner's hands is worth nothing the next day
const ASKED_MS = 24 * 3600_000;

const prefix = (agent: number) => `rizqim-agents:${agent}:`;
const draftKey = (uuid: string) => `${prefix(useDrafts.getState().agent!)}draft:${uuid}`;
const photoKey = (uuid: string, kind: PhotoKind) => `${uuid}:${kind}`;
const storedPhotoKey = (uuid: string, kind: PhotoKind) => `${prefix(useDrafts.getState().agent!)}photo:${photoKey(uuid, kind)}`;

const get = (uuid: string): Draft | undefined => useDrafts.getState().drafts[uuid];

/* ------------------------------------------------------------------ on the phone */

const writes = new Map<string, ReturnType<typeof setTimeout>>();

function write(uuid: string): void {
  clearTimeout(writes.get(uuid));
  writes.delete(uuid);
  const draft = get(uuid);
  // Only looked at: nothing of it is the phone's own
  if (!draft || (draft.stamp === 0 && !draft.dish && !draft.asked && !draft.submit)) return;
  try {
    localStorage.setItem(draftKey(uuid), JSON.stringify(draft));
  } catch {
    // No room, or storage is off: it is in memory and goes to the server
  }
}

export const writeAll = (): void => [...writes.keys()].forEach(write);

function put(uuid: string, draft: Draft): void {
  useDrafts.setState(({ drafts }) => ({ drafts: { ...drafts, [uuid]: draft } }));
  if (!writes.has(uuid)) writes.set(uuid, setTimeout(() => write(uuid), WRITE_MS));
}

const alter = (uuid: string, how: (draft: Draft) => Draft): void => {
  const draft = get(uuid);
  if (draft) put(uuid, how(draft));
};

export function drop(uuid: string): void {
  clearTimeout(writes.get(uuid));
  writes.delete(uuid);
  clearTimeout(pushes.get(uuid));
  pushes.delete(uuid);
  useDrafts.setState(({ drafts }) => ({ drafts: Object.fromEntries(Object.entries(drafts).filter(([key]) => key !== uuid)) }));
  try {
    localStorage.removeItem(draftKey(uuid));
  } catch {
    // storage is off
  }
  void forgetPhoto(storedPhotoKey(uuid, 'outside'));
}

const tellOf = (uuid: string, what: News['what'] | null): void =>
  useDrafts.setState(({ drafts, news }) => {
    const rest = { ...news };
    if (what) rest[uuid] = { what, name: drafts[uuid]?.fields.name ?? '' };
    else delete rest[uuid];
    return { news: rest };
  });

/** It may not be written in any more: the office has it. */
function close(uuid: string): void {
  if (Object.keys(get(uuid)?.dirty ?? {}).length > 0) tellOf(uuid, 'late');
  drop(uuid);
}

/** Any small text of a screen that must outlive a reload (a name being looked for, numbers of the sum). */
export const notes = {
  read<T>(name: string, otherwise: T): T {
    try {
      const text = localStorage.getItem(`${prefix(useDrafts.getState().agent!)}${name}`);
      return text === null ? otherwise : (JSON.parse(text) as T);
    } catch {
      return otherwise;
    }
  },
  write(name: string, value: unknown): void {
    try {
      localStorage.setItem(`${prefix(useDrafts.getState().agent!)}${name}`, JSON.stringify(value));
    } catch {
      // storage is off
    }
  },
};

/* ------------------------------------------------------------------- to the server */

/** null: the place is not this agent's any more. */
let tell: (uuid: string, place: Place | null) => void = () => {};
/** Who else wants to know a place's new state (App: the query cache). */
export const onPlace = (listener: typeof tell): void => {
  tell = listener;
};

/** The server knows no such place of this agent's: what the phone has of it, the owner's name and phone too, goes. */
export function lose(uuid: string): void {
  if (typeof get(uuid)?.version !== 'number') return;
  tellOf(uuid, 'gone');
  drop(uuid);
  tell(uuid, null);
}

const pushes = new Map<string, ReturnType<typeof setTimeout>>();
const running = new Map<string, Promise<void>>();

async function send(uuid: string): Promise<void> {
  // Each round takes the newest state; more rounds than this means the server and the phone do not agree at all
  for (let round = 0; round < 6; round++) {
    const draft = get(uuid);
    const parcel = draft && toSend(draft);
    if (!parcel) return;
    try {
      const place = await call<Place>('PUT', `/places/${uuid}`, { body: parcel.body });
      alter(uuid, (now) => receive(now, place, parcel.sent));
      tell(uuid, place);
    } catch (error) {
      if (isReason(error, 'version_changed') && (error as Refusal).data.place) {
        const place = (error as Refusal).data.place as Place;
        alter(uuid, (now) => receive(now, place));
      } else if (isReason(error, 'place_exists', 'not_editable')) {
        const place = await call<Place>('GET', `/places/${uuid}`);
        tell(uuid, place);
        if (!place.editable) {
          close(uuid);
          throw error;
        }
        alter(uuid, (now) => receive(now, place));
      } else {
        if (isGone(error)) lose(uuid);
        if (isReason(error, 'validation')) {
          const wrong = Object.keys(((error as Refusal).data.errors as object | undefined) ?? {});
          alter(uuid, (now) => hold(now, parcel.sent, wrong, (paths) => wrongWords(paths, parcel.body)));
        }
        throw error;
      }
    }
  }
}

/** Sends what is changed, now. Rejects with what stopped it. */
export function push(uuid: string): Promise<void> {
  const before = running.get(uuid) ?? Promise.resolve();
  const mine = before.catch(() => {}).then(() => send(uuid));
  running.set(uuid, mine);
  const done = () => {
    if (running.get(uuid) === mine) running.delete(uuid);
  };
  mine.then(done, done);
  return mine;
}

const uploads = new Map<string, Promise<void>>();

function upload(uuid: string, kind: PhotoKind): Promise<void> {
  const key = photoKey(uuid, kind);
  const going = uploads.get(key);
  if (going) return going;
  const act = async () => {
    const draft = get(uuid);
    if (!useDrafts.getState().photos[key]?.waiting || (draft && draft.version === null)) return;
    const photo = await keptPhoto(storedPhotoKey(uuid, kind));
    if (!photo) return setPhoto(key, null);
    const form = new FormData();
    form.set('kind', kind);
    form.set('photo', photo, `${kind}.jpg`);
    try {
      const place = await call<Place>('POST', `/places/${uuid}/photo`, { form });
      // Another one was taken meanwhile: it is the one to keep
      if ((await keptPhoto(storedPhotoKey(uuid, kind))) === photo || !get(uuid)) {
        await forgetPhoto(storedPhotoKey(uuid, kind), photo);
        useDrafts.setState(({ photos }) => (photos[key] ? { photos: { ...photos, [key]: { ...photos[key], waiting: false } } } : { photos }));
      }
      alter(uuid, (now) => receive(now, place));
      tell(uuid, place);
    } catch (error) {
      if (isGone(error)) lose(uuid);
      if (error instanceof Refusal && error.status >= 400 && error.status < 500 && error.status !== 429 && error.status !== 401) {
        await forgetPhoto(storedPhotoKey(uuid, kind));
        setPhoto(key, { url: '', waiting: false, refused: sayRefusal(error) });
      }
      throw error;
    }
  };
  const mine = act().finally(() => uploads.delete(key));
  uploads.set(key, mine);
  return mine;
}

async function submit(uuid: string): Promise<void> {
  const draft = get(uuid);
  if (!draft?.submit) return;
  // What the server would not take is still here alone: the office must not get the place without it
  const left = stuck(draft);
  if (left) throw new Refusal(422, 'stuck', left.why || "Yozganlaringizning bir qismi yuborilmadi. Tekshirib, qayta yuboring.");
  try {
    const place = await call<Place>('POST', `/places/${uuid}/submit`, { key: draft.submit });
    close(uuid);
    tell(uuid, place);
  } catch (error) {
    if (error instanceof Refusal && error.status < 500 && error.status !== 429 && error.status !== 401) {
      const told = error.data.missing as { key: string; label: string }[] | undefined;
      const missing = told?.map(({ label }) => label).join(', ');
      const notStaff = told?.some(({ key }) => key === 'staff_phone') ? (draft.fields.work?.staff?.phone ?? undefined) : draft.notStaff;
      alter(uuid, (now) => ({ ...now, submit: undefined, notStaff, refused: missing ? `${error.message} ${missing}.` : sayRefusal(error) }));
    }
    throw error;
  }
}

/** All that waits for the internet, in its order: what is typed, the pictures, the sending for checking. */
export async function settle(uuid: string): Promise<void> {
  await push(uuid);
  for (const kind of ['outside', 'stand'] as const) await upload(uuid, kind);
  await submit(uuid);
}

/** The draft says what went wrong, and is not sent for checking until that is pressed again. */
const stop = (uuid: string, error: unknown): void => alter(uuid, (now) => ({ ...now, submit: undefined, refused: now.refused ?? sayRefusal(error) }));

function schedule(uuid: string, after = PUSH_MS): void {
  clearTimeout(pushes.get(uuid));
  pushes.set(
    uuid,
    setTimeout(() => {
      pushes.delete(uuid);
      settle(uuid).catch((error: unknown) => {
        if (error instanceof NoAnswer) return; // the connection's watch takes it up
        if (!(error instanceof Refusal) || error.status >= 500 || error.reason === 'too_often') return schedule(uuid, AGAIN_MS);
        stop(uuid, error);
      });
    }, after),
  );
}

const waiting = (): string[] => {
  const { drafts, photos } = useDrafts.getState();
  return [
    ...new Set([
      ...Object.values(drafts).filter((draft) => !isSent(draft) || draft.submit).map(({ uuid }) => uuid),
      ...Object.entries(photos).filter(([, photo]) => photo.waiting).map(([key]) => key.split(':')[0]),
    ]),
  ];
};

const sendWaiting = (): void => waiting().forEach((uuid) => schedule(uuid, 0));

useNet.subscribe((now, before) => {
  if (now.online && !before.online) sendWaiting();
});

/* ------------------------------------------------------------------- for the screens */

export function start(name: string): string {
  const uuid = newIdempotencyKey();
  put(uuid, newDraft(uuid, name));
  write(uuid);
  return uuid;
}

export function edit(uuid: string, changes: Partial<Fields>): void {
  // It is not sent for checking behind the back of one who still changes it
  alter(uuid, (draft) => ({ ...change(draft, changes), submit: undefined }));
  schedule(uuid);
}

/** What only the phone keeps: the dish being typed, when the code went out. */
export const keep = (uuid: string, changes: Pick<Draft, 'dish'> | Pick<Draft, 'asked'> | Pick<Draft, 'refused'>): void => alter(uuid, (draft) => ({ ...draft, ...changes }));

/** A place the server told of. */
export function adopt(place: Place): void {
  const draft = get(place.uuid);
  if (place.editable && useDrafts.getState().news[place.uuid]) tellOf(place.uuid, null);
  if (!place.editable) {
    if (draft) close(place.uuid);
  } else if (!draft) useDrafts.setState(({ drafts }) => ({ drafts: { ...drafts, [place.uuid]: draftOf(place) } }));
  else if (place.version >= (draft.version ?? 0)) put(place.uuid, receive(draft, place));
}

/** false: it was changed on the way, and is not sent. */
export async function sendForChecking(uuid: string): Promise<boolean> {
  alter(uuid, (draft) => ({ ...draft, submit: draft.submit ?? newIdempotencyKey(), refused: undefined }));
  write(uuid);
  try {
    await settle(uuid);
  } catch (error) {
    if (!(error instanceof NoAnswer)) stop(uuid, error);
    throw error;
  }
  alter(uuid, (draft) => ({ ...draft, refused: "Yuborish paytida joy o'zgartirildi. Qayta yuboring." }));
  return !get(uuid);
}

const setPhoto = (key: string, photo: Photo | null): void =>
  useDrafts.setState(({ photos }) => {
    const rest = { ...photos };
    if (rest[key]?.url) URL.revokeObjectURL(rest[key].url);
    if (photo) rest[key] = photo;
    else delete rest[key];
    return { photos: rest };
  });

/** false: it cannot be read as a picture. */
export async function takePhoto(uuid: string, kind: PhotoKind, file: Blob): Promise<boolean> {
  const photo = await shrink(file);
  const key = photoKey(uuid, kind);
  if (!photo) {
    setPhoto(key, { url: '', waiting: false, refused: "Rasmni o'qib bo'lmadi. Qayta suratga oling." });
    return false;
  }
  await keepPhoto(storedPhotoKey(uuid, kind), photo);
  setPhoto(key, { url: URL.createObjectURL(photo), waiting: true });
  schedule(uuid, 0);
  return true;
}

export const usePhoto = (uuid: string, kind: PhotoKind): Photo | undefined => useDrafts((state) => state.photos[photoKey(uuid, kind)]);

const storedKeys = (start: string): string[] => {
  try {
    return Object.keys(localStorage).filter((name) => name.startsWith(start));
  } catch {
    return [];
  }
};

/** The agent is known: their drafts come off the phone, and what waits goes out. */
export function openDrafts(agent: number): void {
  // Signed in again in the middle of work
  if (useDrafts.getState().agent === agent) return sendWaiting();
  const drafts: Record<string, Draft> = {};
  const start = `${prefix(agent)}draft:`;
  useDrafts.setState({ agent, drafts, photos: {}, news: {} });
  for (const key of storedKeys(start)) {
    try {
      const draft = JSON.parse(localStorage.getItem(key) ?? 'null') as Draft | null;
      const needed = draft && (draft.version === null || stuck(draft) || draft.dish || draft.submit || Date.now() - (draft.asked?.at ?? 0) < ASKED_MS);
      if (needed) drafts[draft.uuid] = draft;
      else localStorage.removeItem(key);
    } catch {
      // Not readable: it stays where it is, the others are opened
    }
  }
  useDrafts.setState({ drafts });
  void (async () => {
    const before = `${prefix(agent)}photo:`;
    for (const stored of await keptPhotoKeys(before)) {
      const photo = await keptPhoto(stored);
      const key = stored.slice(before.length);
      if (photo && !useDrafts.getState().photos[key]) setPhoto(key, { url: URL.createObjectURL(photo), waiting: true });
    }
    sendWaiting();
  })();
}

/** A blocked agent's phone keeps nothing of the restaurants. */
export async function forgetAgent(agent: number): Promise<void> {
  if (useDrafts.getState().agent === agent) {
    Object.keys(useDrafts.getState().drafts).forEach(drop);
    useDrafts.setState({ agent: null, drafts: {}, photos: {}, news: {} });
  }
  storedKeys(prefix(agent)).forEach((key) => localStorage.removeItem(key));
  await forgetPhotos(prefix(agent));
}

if (typeof window !== 'undefined') {
  window.addEventListener('pagehide', writeAll);
  document.addEventListener('visibilitychange', () => {
    if (document.hidden) writeAll();
  });
}
