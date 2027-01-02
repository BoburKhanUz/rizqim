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
    draft = hold(draft, toSend(draft)!.sent, ['address'], () => "Manzil noto'g'ri");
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
    for (const name of ['agents.place.draft', 'agents.place.agreed', 'agents.place.lead']) {
      const place = answer<Place>(name);
      const mine = missingIn(draftOf(place), { minDishes: 3, photo: false });
      expect([...mine].sort(), name).toEqual(place.missing.map(({ key }) => key).sort());
    }
  });

  it('asks anew when the owner who agreed is no longer written', () => {
    const draft = draftOf({ ...returned, owner_phone: null, owner_name: null });
    expect(missingIn(draft, rule)).toEqual(['consent']);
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

  it('delivery without a price is not whole; a price of nothing is', () => {
    const work = (delivery_fee: string | null, delivery = true) => change(draftOf(returned), { work: { ...returned.work!, delivery, pickup: true, delivery_fee } });
    expect(missingIn(work(null), rule)).toEqual(['delivery']);
    expect(missingIn(work('0'), rule)).toEqual([]);
    expect(missingIn(work(null, false), rule)).toEqual([]);
  });

  it('joins the menus of two phones by the dish: what was done here wins, what the other did stays', () => {
    const dish = (key: string, name: string, price = '1000') => ({ key, name, price, category_id: 1 });
    const was = { ...returned, menu: [dish('a', 'Osh'), dish('b', 'Somsa'), dish('c', 'Non'), dish('d', 'Choy')] };
    // Here: Osh is dearer, Somsa is taken out, Norin and Manti are new
    let draft = change(draftOf(was), { menu: [dish('a', 'Osh', '2000'), dish('c', 'Non'), dish('d', 'Choy'), dish('m', 'Manti', '7000'), dish('n', 'Norin')] });
    // There: another price of Osh, Non by another name, Choy taken out, Manti of its own, Shurva new
    const theirs = { ...was, version: 9, menu: [dish('a', 'Osh', '3000'), dish('b', 'Somsa'), dish('c', 'Patir'), dish('x', 'manti ', '9000'), dish('s', 'Shurva')] };
    draft = receive(draft, theirs);
    expect(draft.fields.menu.map(({ key, name, price }) => `${key} ${name} ${price}`)).toEqual(['a Osh 2000', 'c Patir 1000', 'm Manti 7000', 'n Norin 1000', 's Shurva 1000']);
    expect(toSend(draft)?.body).toMatchObject({ version: 9, menu: draft.fields.menu });
  });

  it('the answer to an earlier sending of the menu brings back nothing taken out since', () => {
    const dish = (key: string) => ({ key, name: key, price: '1000', category_id: 1 });
    let draft = change(draftOf({ ...returned, menu: [] }), { menu: [dish('a'), dish('b')] });
    const { sent } = toSend(draft)!;
    draft = change(draft, { menu: [dish('b')] });
    draft = receive(draft, { ...returned, version: 9, menu: [dish('a'), dish('b')] }, sent);
    expect(draft.fields.menu.map(({ key }) => key)).toEqual(['b']);
  });
});
