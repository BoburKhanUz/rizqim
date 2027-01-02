import { describe, expect, it } from 'vitest';
import type { Place } from '../api';
import { change, draftOf, hold, missingIn, newDraft, nextStep, receive, toSend } from './draft';
import { answer } from '../test/fixtures';

const returned = answer<Place>('agents.place.returned');
const rule = { minDishes: 2, photo: false };

describe('the draft of a place', () => {
  it('goes to the server once it has a name and a kind, whole', () => {
    let draft = newDraft('u1', 'Choyxona');
    draft = change(draft, { address: 'Navoiy 1' });
    expect(toSend(draft)).toBeNull();
    draft = change(draft, { kind: 'teahouse' });
    expect(toSend(draft)?.body).toEqual({ version: null, name: 'Choyxona', kind: 'teahouse', address: 'Navoiy 1' });
  });

  it('sends only what was changed, and keeps half a number to itself', () => {
    let draft = change(draftOf(returned), { owner_phone: '+9989011', tin: '12' });
    expect(toSend(draft)).toBeNull();
    draft = change(draft, { owner_phone: '+998901112233', tin: '' });
    expect(toSend(draft)?.body).toEqual({ version: returned.version, owner_phone: '+998901112233', tin: null });
  });

  it('takes the newer state of the server, but not over what was typed since', () => {
    let draft = change(draftOf(returned), { name: 'Yangi nom' });
    const parcel = toSend(draft)!;
    draft = change(draft, { address: 'Yozilayotgan manzil' });
    draft = receive(draft, { ...returned, version: 9, name: 'Yangi nom', address: 'Eski', owner_name: 'Vali aka' }, parcel.sent);
    expect(draft.fields).toMatchObject({ name: 'Yangi nom', address: 'Yozilayotgan manzil', owner_name: 'Vali aka' });
    expect(toSend(draft)?.body).toEqual({ version: 9, address: 'Yozilayotgan manzil' });
  });

  it('a change made while the same field was on its way is sent again', () => {
    let draft = change(draftOf(returned), { address: 'A' });
    const { sent } = toSend(draft)!;
    draft = change(draft, { address: 'AB' });
    draft = receive(draft, { ...returned, version: 5, address: 'A' }, sent);
    expect(draft.fields.address).toBe('AB');
    expect(toSend(draft)?.body).toEqual({ version: 5, address: 'AB' });
  });

  it('does not send again what the server found wrong until it is changed', () => {
    let draft = change(draftOf(returned), { address: 'x', owner_name: 'y' });
    draft = hold(draft, toSend(draft)!.sent, ['address'], "Manzil noto'g'ri");
    expect(toSend(draft)?.body).toEqual({ version: 4, owner_name: 'y' });
    expect(draft.refused).toBe("Manzil noto'g'ri");
    draft = change(draft, { address: 'z' });
    expect(toSend(draft)?.body).toMatchObject({ address: 'z' });
    expect(draft.refused).toBeUndefined();
  });

  it('names what is missing as the server does', () => {
    const nothing = change(newDraft('u1', 'Choyxona'), { kind: 'teahouse' });
    expect(missingIn(nothing, rule)).toEqual(['point', 'address', 'district', 'photo', 'consent', 'dishes', 'way', 'hours', 'staff']);
    expect(missingIn(draftOf(returned), rule)).toEqual([]);
    const fee = (delivery_fee: string | null) => change(draftOf(returned), { work: { ...returned.work!, delivery: true, delivery_fee } });
    expect([missingIn(fee(null), rule), missingIn(fee('0'), rule)]).toEqual([['delivery'], []]);
    for (const name of ['agents.place.draft', 'agents.place.agreed', 'agents.place.lead']) {
      const place = answer<Place>(name);
      const mine = missingIn(draftOf(place), { minDishes: 3, photo: false });
      expect([...mine].sort(), name).toEqual(place.missing.map(({ key }) => key).sort());
    }
  });

  it("keeps the server's word on a staff phone that is an agent's until another is typed", () => {
    const work = { ...returned.work!, staff: { self: false, name: 'Dilnoza', phone: '+998935550022' } };
    const draft = draftOf({ ...returned, work, missing: [{ key: 'staff_phone', label: '' }] });
    expect(missingIn(draft, rule)).toEqual(['staff_phone']);
    expect(nextStep(draft, rule)).toBe(4);
    expect(missingIn(change(draft, { work: { ...work, staff: { ...work.staff, phone: '+998935550023' } } }), rule)).toEqual([]);
  });

  it('goes on at the first step with something left', () => {
    expect(nextStep(draftOf(returned), rule)).toBe(4);
    expect(nextStep(change(draftOf(returned), { menu: [] }), rule)).toBe(3);
  });
});
