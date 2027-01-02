import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import type { Place } from '../api';
import { answer } from '../test/fixtures';
import { placeWith, Server } from '../test/server';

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

describe('the drafts on the phone', () => {
  let server: Server;
  beforeEach(() => {
    vi.useFakeTimers();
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
});
