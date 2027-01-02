import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import type { Place } from '../api';
import { answer } from '../test/fixtures';
import { placeWith, Server } from '../test/server';

vi.mock('../../lib/telegram', async (real) => ({ ...(await real<typeof import('../../lib/telegram')>()), getInitData: () => `user=${encodeURIComponent('{"id":501}')}&hash=test` }));

// Each load is the app opened anew: the modules are fresh, the phone's storage stays
async function load(agent = 7) {
  vi.resetModules();
  const store = await import('./store');
  const { useNet } = await import('../net');
  const { Refusal } = await import('../api');
  store.openDrafts(agent);
  return { ...store, useNet, Refusal, draft: (uuid: string) => store.useDrafts.getState().drafts[uuid] };
}

const dish = { key: 'a', name: 'Osh', price: '45000', category_id: 1 };

/** An answer "no" with any data of its own. */
const refusal = (status: number, data: object) => ({ status, response: { success: false, message: 'menu.1.price...', data } });
const badPrice = refusal(422, { reason: 'validation', errors: { 'menu.1.price': ['menu.1.price...'] } });

/** IndexedDB as far as photos.ts asks it: every reading gives a new object, as the browser does. */
function phoneStore(): Map<string, Blob> {
  const kept = new Map<string, Blob>();
  const answered = <T>(result: T) => ({ result });
  const store = {
    put: (blob: Blob, key: string) => answered(void kept.set(key, blob)),
    get: (key: string) => answered(kept.has(key) ? new Blob([kept.get(key)!], { type: 'image/jpeg' }) : undefined),
    delete: (key: string) => answered(void kept.delete(key)),
    getAllKeys: () => answered([...kept.keys()]),
  };
  const later = (act: () => void) => void Promise.resolve().then(act);
  const database = {
    transaction: () => {
      const transaction = { objectStore: () => store, oncomplete: () => {} };
      later(() => transaction.oncomplete());
      return transaction;
    },
  };
  vi.stubGlobal('indexedDB', {
    open: () => {
      const request = { result: database, onsuccess: () => {} };
      later(() => request.onsuccess());
      return request;
    },
  });
  return kept;
}

describe('the drafts on the phone', () => {
  let server: Server;
  beforeEach(() => {
    vi.useFakeTimers();
    localStorage.clear();
    server = new Server();
  });
  afterEach(() => {
    vi.useRealTimers();
    vi.unstubAllGlobals();
  });

  it('what is typed is there when the app is opened again, half a dish too', async () => {
    server.online = false;
    const first = await load();
    const uuid = first.start('Namuna');
    first.edit(uuid, { kind: 'cafe', owner_phone: '+99890', menu: [dish] });
    first.keep(uuid, { dish: { key: null, name: 'Lag', price: '3', category_id: null } });
    await vi.advanceTimersByTimeAsync(400);

    const again = await load();
    expect(again.draft(uuid)).toMatchObject({ version: null, fields: { name: 'Namuna', kind: 'cafe', owner_phone: '+99890', menu: [dish] }, dish: { name: 'Lag', price: '3' } });
  });

  it('the last letters are kept when the app is closed at once', async () => {
    server.online = false;
    const first = await load();
    const uuid = first.start('Namuna');
    first.edit(uuid, { owner_name: 'Karim' });
    window.dispatchEvent(new Event('pagehide'));
    expect((await load()).draft(uuid).fields.owner_name).toBe('Karim');
  });

  it("one agent does not see another's drafts on the same phone", async () => {
    server.online = false;
    const uuid = (await load(7)).start('Namuna');
    expect((await load(8)).draft(uuid)).toBeUndefined();
    expect((await load(7)).draft(uuid)).toBeDefined();
  });

  it('goes to the server by itself when the internet is back', async () => {
    server.online = false;
    const { start, edit, draft, useNet } = await load();
    const uuid = start('Namuna');
    edit(uuid, { kind: 'cafe' });
    await vi.advanceTimersByTimeAsync(2_000);
    expect(useNet.getState().online).toBe(false);
    expect(server.sent).toHaveLength(0);

    server.online = true;
    server.answers['PUT /places/:uuid'] = placeWith('agents.place.draft', { uuid, name: 'Namuna', kind: 'cafe', version: 1 });
    useNet.getState().answered();
    await vi.advanceTimersByTimeAsync(10);
    expect(server.to('PUT', uuid)[0].body).toEqual({ version: null, name: 'Namuna', kind: 'cafe' });
    expect(draft(uuid).version).toBe(1);
  });

  it('takes in the change of another phone and keeps its own', async () => {
    const { adopt, edit, push, draft } = await load();
    const place = answer<Place>('agents.place.draft');
    adopt(place);
    edit(place.uuid, { name: 'Mening nomim' });
    server.answers['PUT /places/:uuid'] = 'agents.update.409.version_changed';
    const theirs = answer<{ place: Place }>('agents.update.409.version_changed').place;
    const pushed = push(place.uuid).catch(() => {});
    await vi.advanceTimersByTimeAsync(0);
    await pushed;
    expect(server.to('PUT', place.uuid)[1].body).toMatchObject({ version: theirs.version, name: 'Mening nomim' });
    expect(draft(place.uuid).fields).toMatchObject({ name: 'Mening nomim', address: theirs.address ?? '' });
  });

  it('a refusal of the sending is said on the draft, and it does not go again behind the back', async () => {
    const { adopt, sendForChecking, draft, Refusal } = await load();
    const place = answer<Place>('agents.place.agreed');
    adopt(place);
    server.answers['POST /places/:uuid/submit'] = 'agents.submit.422.incomplete';
    await expect(sendForChecking(place.uuid)).rejects.toBeInstanceOf(Refusal);
    expect(draft(place.uuid)).toMatchObject({ submit: undefined });
    expect(draft(place.uuid).refused).toContain("Hali hammasi to'ldirilmagan.");
    expect(draft(place.uuid).refused).toContain('Ish vaqti');
    expect(server.to('POST', '/submit')[0].key).toBeTruthy();
  });

  it('a refusal of what is typed stops the sending too, in words', async () => {
    const { adopt, edit, sendForChecking, draft, Refusal } = await load();
    const place = answer<Place>('agents.place.agreed');
    adopt(place);
    edit(place.uuid, { owner_name: 'Karim' });
    server.answers['PUT /places/:uuid'] = 'agents.update.429.too_many_places';
    await expect(sendForChecking(place.uuid)).rejects.toBeInstanceOf(Refusal);
    expect(server.to('POST', '/submit')).toHaveLength(0);
    expect(draft(place.uuid).submit).toBeUndefined();
    expect(draft(place.uuid).refused).toContain('Ertaga davom eting.');
  });

  it('pressed without internet, the sending waits through a closed app and goes once', async () => {
    const first = await load();
    const place = answer<Place>('agents.place.agreed');
    first.adopt(place);
    server.online = false;
    await expect(first.sendForChecking(place.uuid)).rejects.toThrow("Internet yo'q");
    await vi.advanceTimersByTimeAsync(400);
    const key = first.draft(place.uuid).submit;
    expect(key).toBeTruthy();

    server.online = true;
    server.answers['POST /places/:uuid/submit'] = 'agents.submit';
    const again = await load();
    await vi.advanceTimersByTimeAsync(50);
    expect(server.to('POST', '/submit')).toMatchObject([{ key }]);
    expect(again.draft(place.uuid)).toBeUndefined();
  });

  it('what the server refused is not left out of the sending: it stops, and says which dish', async () => {
    const { adopt, edit, sendForChecking, draft } = await load();
    const place = answer<Place>('agents.place.agreed');
    adopt(place);
    server.answers['PUT /places/:uuid'] = badPrice;
    server.answers['POST /places/:uuid/submit'] = 'agents.submit';
    edit(place.uuid, { menu: [dish, { ...dish, key: 'b', name: 'Norin' }] });
    await vi.advanceTimersByTimeAsync(1_000);
    expect(draft(place.uuid).refused).toBe('"Norin" taomining narxi qabul qilinmadi. Tekshirib, to\'g\'rilang.');

    await expect(sendForChecking(place.uuid)).rejects.toThrow('"Norin" taomining narxi');
    expect(server.to('POST', '/submit')).toHaveLength(0);
    expect(draft(place.uuid)).toMatchObject({ submit: undefined, refused: expect.stringContaining('"Norin" taomining narxi') });
    expect(draft(place.uuid).fields.menu).toHaveLength(2);
  });

  it('what the server has not taken stays when the app is opened again', async () => {
    const first = await load();
    const place = answer<Place>('agents.place.draft');
    first.adopt(place);
    server.answers['PUT /places/:uuid'] = badPrice;
    first.edit(place.uuid, { menu: [dish, { ...dish, key: 'b', name: 'Norin' }], owner_phone: '+99890' });
    await vi.advanceTimersByTimeAsync(1_000);

    const again = await load();
    expect(again.draft(place.uuid).fields).toMatchObject({ menu: [{ name: 'Osh' }, { name: 'Norin' }], owner_phone: '+99890' });
    expect(again.draft(place.uuid).refused).toContain('"Norin"');
  });

  it('a picture of before a restart goes once, and is off the phone then', async () => {
    const kept = phoneStore();
    const place = answer<Place>('agents.place.draft');
    kept.set(`rizqim-agents:7:photo:${place.uuid}:outside`, new Blob(['x']));
    server.answers['POST /places/:uuid/photo'] = { ...place, photo_at: place.created_at };
    server.answers['PUT /places/:uuid'] = place;
    const { adopt, edit, useDrafts } = await load();
    adopt(place);
    await vi.advanceTimersByTimeAsync(50);
    expect(server.to('POST', '/photo')).toHaveLength(1);
    expect(useDrafts.getState().photos[`${place.uuid}:outside`]?.waiting).toBe(false);
    expect(kept.size).toBe(0);

    edit(place.uuid, { owner_name: 'Karim' });
    await vi.advanceTimersByTimeAsync(1_000);
    expect(server.to('POST', '/photo')).toHaveLength(1);
  });

  it('a change made while the place was being sent is not lost in silence', async () => {
    const place = answer<Place>('agents.place.agreed');
    const sent = placeWith('agents.place.in_review', { uuid: place.uuid });

    // Before the server had it: it is not sent, and that is said
    const first = await load();
    first.adopt(place);
    first.edit(place.uuid, { owner_name: 'Karim' });
    Object.defineProperty(server.answers, 'PUT /places/:uuid', { configurable: true, get: () => (first.edit(place.uuid, { owner_name: 'Karim aka' }), place) });
    server.answers['POST /places/:uuid/submit'] = sent;
    expect(await first.sendForChecking(place.uuid)).toBe(false);
    expect(server.to('POST', '/submit')).toHaveLength(0);
    expect(first.draft(place.uuid).refused).toBe("Yuborish paytida joy o'zgartirildi. Qayta yuboring.");
    first.drop(place.uuid);

    // After it: the office has the place without it
    const again = await load(8);
    again.adopt(place);
    Object.defineProperty(server.answers, 'POST /places/:uuid/submit', { get: () => (again.edit(place.uuid, { address: 'Kech' }), sent) });
    expect(await again.sendForChecking(place.uuid)).toBe(true);
    expect(again.draft(place.uuid)).toBeUndefined();
    expect(again.useDrafts.getState().news[place.uuid]).toMatchObject({ what: 'late' });
  });

  it("a place that is another agent's now leaves the phone, and that is said", async () => {
    const { adopt, edit, draft, useDrafts } = await load();
    await import('../session');
    const place = answer<Place>('agents.place.draft');
    adopt(place);
    server.answers['PUT /places/:uuid'] = 'agents.404.not_found';
    edit(place.uuid, { owner_name: 'Karim' });
    await vi.advanceTimersByTimeAsync(1_500);
    expect(draft(place.uuid)).toBeUndefined();
    expect(Object.keys(localStorage).filter((key) => key.includes(place.uuid))).toEqual([]);
    expect(useDrafts.getState().news[place.uuid]).toEqual({ what: 'gone', name: place.name });
  });

  it('while the app is switched off the drafts and the pictures stay, and go out once it is on', async () => {
    const kept = phoneStore();
    const place = answer<Place>('agents.place.draft');
    const photo = `rizqim-agents:7:photo:${place.uuid}:outside`;
    kept.set(photo, new Blob(['x']));
    const { adopt, edit, draft } = await load();
    const { useSession } = await import('../session');
    adopt(place);
    for (const way of ['GET /me', 'PUT /places/:uuid', 'POST /places/:uuid/photo']) server.answers[way] = 'agents.404.not_found';
    await vi.advanceTimersByTimeAsync(50);
    edit(place.uuid, { owner_name: 'Karim' });
    await vi.advanceTimersByTimeAsync(1_500);
    expect(useSession.getState().phase).toBe('off');
    expect(draft(place.uuid).fields.owner_name).toBe('Karim');
    expect(draft(place.uuid).refused).toBeUndefined();
    expect([...kept.keys()]).toEqual([photo]);

    Object.assign(server.answers, { 'GET /me': { ...answer<object>('agents.me'), id: 7 }, 'PUT /places/:uuid': { ...place, version: 9, owner_name: 'Karim' }, 'POST /places/:uuid/photo': { ...place, version: 9 } });
    await useSession.getState().enter();
    await vi.advanceTimersByTimeAsync(100);
    expect(useSession.getState().phase).toBe('ready');
    expect(draft(place.uuid).version).toBe(9);
    expect(kept.size).toBe(0);
  });

  it('a blocked agent leaves nothing of the restaurants on the phone, another agent keeps theirs', async () => {
    const kept = phoneStore();
    kept.set('rizqim-agents:7:photo:x:outside', new Blob(['x']));
    kept.set('rizqim-agents:8:photo:y:outside', new Blob(['y']));
    server.answers['GET /me'] = { ...answer<object>('agents.me'), id: 7 };
    await load(8).then(({ start }) => start('Boshqaning joyi'));
    const first = await load(7);
    const session = (await import('../session')).useSession;
    await session.getState().enter();
    first.start('Namuna');
    server.answers['POST /session'] = 'agents.session.403.blocked';
    await session.getState().enter();
    await vi.advanceTimersByTimeAsync(400);
    expect(session.getState().phase).toBe('refused');
    expect(Object.keys(localStorage).filter((key) => key.startsWith('rizqim-agents:7:'))).toEqual([]);
    expect(Object.keys(localStorage).filter((key) => key.startsWith('rizqim-agents:8:'))).toHaveLength(1);
    expect([...kept.keys()]).toEqual(['rizqim-agents:8:photo:y:outside']);
  });

  it('the same in a launch of its own: who was here is known by the Telegram account', async () => {
    server.answers['GET /me'] = { ...answer<object>('agents.me'), id: 7 };
    await load(7);
    await (await import('../session')).useSession.getState().enter();
    (await import('./store')).start('Namuna');

    server.answers['POST /session'] = 'agents.session.403.blocked';
    vi.resetModules();
    await (await import('../session')).useSession.getState().enter();
    await vi.advanceTimersByTimeAsync(50);
    expect(Object.keys(localStorage).filter((key) => key.startsWith('rizqim-agents:7:'))).toEqual([]);
  });
});
