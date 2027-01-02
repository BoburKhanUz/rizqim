import { act, screen, waitFor, within } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { platform } from '../../platform';
import type { Place } from '../api';
import { edit, useDrafts } from '../drafts/store';
import { answer, fixture } from '../test/fixtures';
import { at, fill, openApp, press } from '../test/open';
import { placeWith, Server } from '../test/server';

vi.mock('../../lib/telegram', async (real) => ({ ...(await real<typeof import('../../lib/telegram')>()), getInitData: vi.fn(() => 'user=1&hash=test') }));

const uuid = '0198c0de-0000-4000-8000-000000000001';
const fields = () => useDrafts.getState().drafts[uuid].fields;

let server: Server;
/** The server's place, which takes in what is sent. */
function serve(place: object): void {
  let now = { ...place, uuid } as Place;
  Object.defineProperty(server.answers, `GET /places/${uuid}`, { get: () => now, enumerable: true });
  Object.defineProperty(server.answers, `PUT /places/${uuid}`, {
    enumerable: true,
    get: () => {
      const { version, point, district_id, ...body } = server.to('PUT', uuid).at(-1)!.body as Record<string, unknown>;
      now = { ...now, ...body, version: Number(version) + 1 };
      if (point) now = { ...now, ...(point as { lat: number; lng: number }) };
      if (district_id !== undefined) now = { ...now, district: { id: district_id as number, name: '' } };
      return now;
    },
  });
}

beforeEach(() => {
  window.dispatchEvent(new Event('pagehide'));
  localStorage.clear();
  server = new Server();
  vi.spyOn(platform, 'haptic').mockImplementation(() => {});
});
afterEach(() => {
  vi.restoreAllMocks();
  vi.unstubAllGlobals();
});

describe('1: about the place', () => {
  it('does not go on without a kind, and with one lets the rest wait', async () => {
    serve(placeWith('agents.place.draft', { kind: null, lat: null, lng: null, address: null, photo_at: null }));
    openApp(`/joylar/${uuid}/1`);
    await screen.findByText('Joy haqida');
    press('Davom etish');
    expect(await screen.findByText('Joyning turini tanlang.')).toBeInTheDocument();
    expect(at()).toBe(`/joylar/${uuid}/1`);

    press('Kafe');
    press("Keyin to'ldiraman, davom etish");
    await waitFor(() => expect(at()).toBe(`/joylar/${uuid}/2`));
    await waitFor(() => expect(server.to('PUT', uuid)[0]?.body).toMatchObject({ kind: 'cafe' }), { timeout: 2_000 });
  });
});

it('the office is told where the phone was and how exactly it knew', async () => {
  Object.defineProperty(navigator, 'geolocation', { configurable: true, value: { getCurrentPosition: (say: (at: object) => void) => say({ coords: { latitude: 41.3, longitude: 69.2, accuracy: 18.6 } }) } });
  serve(placeWith('agents.place.draft', { lat: null, lng: null }));
  server.answers['GET /geocode/reverse'] = { address: 'Namuna', district: null };
  openApp(`/joylar/${uuid}/1`);
  await waitFor(() => expect(server.to('PUT', uuid)[0]?.body).toMatchObject({ point: { lat: 41.3, lng: 69.2, seen_lat: 41.3, seen_lng: 69.2, seen_accuracy_m: 19 } }), { timeout: 2_000 });
  expect(Object.keys((server.to('PUT', uuid)[0].body as { point: object }).point)).toHaveLength(5);
  Reflect.deleteProperty(navigator, 'geolocation');
});

describe("2: the restaurant's owner says yes", () => {
  it('asks for a whole number, sends the code, and takes its six digits', async () => {
    serve(placeWith('agents.place.draft', { owner_phone: null }));
    server.answers['POST /places/:uuid/consent/send'] = 'agents.consent_send';
    openApp(`/joylar/${uuid}/2`);
    await screen.findByLabelText('Restoran egasining telefoni');
    fill('Restoran egasining telefoni', '90 123');
    press('Kod yuborish');
    expect(await screen.findByRole('alert')).toHaveTextContent("Raqamni to'liq yozing: 9 ta raqam.");
    expect(server.to('POST', '/consent/send')).toHaveLength(0);

    fill('Restoran egasining telefoni', '90 123 45 67');
    press('Kod yuborish');
    const boxes = await screen.findByLabelText('6 xonali kod');
    expect(server.to('PUT', uuid)[0].body).toMatchObject({ owner_phone: '+998901234567' });
    expect(server.to('POST', '/consent/send')[0].body).toEqual({ channel: 'auto' });
    expect(screen.getByRole('button', { name: /SMS yuborish 0:/ })).toBeDisabled();

    server.answers['POST /places/:uuid/consent'] = 'agents.consent.422.code_invalid';
    fill('6 xonali kod', '111111');
    press('Tasdiqlash');
    expect(await screen.findByRole('alert')).toHaveTextContent("Kod noto'g'ri.");
    expect(boxes).toHaveValue('');

    server.answers['POST /places/:uuid/consent'] = placeWith('agents.place.agreed', { uuid, version: 9, owner_phone: '+998901234567' });
    fill('6 xonali kod', '222222');
    press('Tasdiqlash');
    await waitFor(() => expect(at()).toBe(`/joylar/${uuid}/3`));
    const [first, second] = server.to('POST', '/consent');
    expect(first.key).not.toBe(second.key);
  });

  it('says when to try again, unless that is no matter of minutes', async () => {
    serve(placeWith('agents.place.draft'));
    const wait = (retry_in: number) => {
      const refused = fixture('agents.consent_send.429.too_many_codes');
      server.answers['POST /places/:uuid/consent/send'] = { ...refused, response: { ...(refused.response as object), data: { reason: 'too_many_codes', retry_in } } };
    };
    wait(600);
    openApp(`/joylar/${uuid}/2`);
    await screen.findByLabelText('Restoran egasining telefoni');
    fill('Restoran egasining telefoni', '90 123 45 67');
    press('Kod yuborish');
    expect(await screen.findByRole('alert')).toHaveTextContent("10 daqiqadan keyin qayta urinib ko'ring.");
    wait(20 * 86400);
    press('Kod yuborish');
    await waitFor(() => expect(screen.getByRole('alert')).toHaveTextContent("Keyinroq urinib ko'ring."));
    expect(screen.getByRole('alert')).not.toHaveTextContent('daqiqadan');
  });

  it('without internet the code waits and the menu does not', async () => {
    serve(placeWith('agents.place.draft'));
    openApp(`/joylar/${uuid}/2`);
    await screen.findByLabelText('Restoran egasining telefoni');
    window.dispatchEvent(new Event('offline'));
    expect(await screen.findByRole('button', { name: 'Kod uchun internet kerak' })).toBeDisabled();
    press("Internet kelguncha menyuni to'ldirish");
    await waitFor(() => expect(at()).toBe(`/joylar/${uuid}/3`));
  });
});

describe('3: the menu', () => {
  it('writes one dish after another, and shows the one without a price', async () => {
    serve(placeWith('agents.place.draft', { menu: [] }));
    const { categories } = answer<{ categories: { id: number; name: string }[] }>('agents.me');
    openApp(`/joylar/${uuid}/3`);
    await screen.findByText('Birinchi taomni yozing');
    press('Taom yozish');
    press('Saqlash va yana');
    expect(screen.getByRole('alert')).toHaveTextContent('Taomning nomini yozing.');

    fill('Nomi', 'Osh');
    fill("Narxi, so'm", '45 000');
    press(categories[0].name);
    press('Saqlash va yana');
    expect(screen.getByLabelText('Nomi')).toHaveValue('');
    expect(screen.getByLabelText('Nomi')).toHaveFocus();
    expect(screen.getByRole('button', { name: categories[0].name })).toHaveAttribute('aria-pressed', 'true');

    // Closed with a name on it: it is kept, and asks for its price
    fill('Nomi', 'Norin');
    press('Yopish');
    expect(fields().menu).toMatchObject([{ name: 'Osh', price: '45000', category_id: categories[0].id }, { name: 'Norin', price: null }]);
    expect(screen.getByText('Narxi yozilmagan')).toBeInTheDocument();
    press('Narx yozish');
    press("Menyudan o'chirish");
    expect(fields().menu).toHaveLength(1);
  });
});

it('a dish being changed here while another phone took it out is not lost', async () => {
  const osh = { key: 'a', name: 'Osh', price: '45000.00', category_id: 1 };
  serve(placeWith('agents.place.draft', { menu: [osh] }));
  openApp(`/joylar/${uuid}/3`);
  press(await screen.findByRole('button', { name: /^Osh/ }).then(() => /^Osh/));
  act(() => edit(uuid, { menu: [] }));
  fill("Narxi, so'm", '50000');
  press('Saqlash');
  expect(fields().menu).toMatchObject([{ key: 'a', name: 'Osh', price: '50000' }]);
});

describe('4: how it works', () => {
  it('says what is still missing and where, and sends nothing', async () => {
    serve(placeWith('agents.place.draft', { menu: [], work: null }));
    openApp(`/joylar/${uuid}/4`);
    await screen.findByText('Ish tartibi');
    press('Tekshirishga yuborish');
    const box = (await screen.findByText("Yuborishdan oldin to'ldiring")).closest('section')!;
    expect(within(box).getAllByRole('button', { name: "To'ldirish" }).length).toBeGreaterThan(1);
    expect(server.to('POST', '/submit')).toHaveLength(0);
  });

  it('invents nothing about the delivery, and keeps nothing for having been looked at', async () => {
    serve(placeWith('agents.place.draft', { work: null }));
    openApp(`/joylar/${uuid}/4`);
    await screen.findByText('Ish tartibi');
    expect(fields().work).toBeNull();
    const own = screen.getByRole('button', { name: /O'zi yetkazadi/ });
    expect(own).toHaveAttribute('aria-pressed', 'false');
    expect(screen.getByRole('button', { name: /Olib ketish/ })).toHaveAttribute('aria-pressed', 'false');
    expect(screen.queryByText('Yetkazish narxi')).not.toBeInTheDocument();
    expect(screen.getByRole('button', { name: /Ish vaqti/ })).toHaveTextContent('09:00 – 22:00');

    press('Tekshirishga yuborish');
    expect(screen.getByText('Kamida bittasini tanlang.')).toBeInTheDocument();
    expect(screen.getByText('Buyurtma kimga kelishini belgilang.')).toBeInTheDocument();
    expect(screen.queryByText('Ish vaqtini yozing.')).not.toBeInTheDocument();

    press(/O'zi yetkazadi/);
    expect(fields().work).toEqual({ delivery: true, pickup: false, delivery_fee: null, open: '09:00', close: '22:00', staff: null });
    expect(screen.getByText("Yetkazish narxini yozing. Bepul bo'lsa, 0 yozing.")).toBeInTheDocument();
    press(/Yetkazish narxi/);
    expect(screen.getByLabelText("So'mda, bepul bo'lsa 0")).toHaveValue('');
    fill("So'mda, bepul bo'lsa 0", '0');
    press('Tayyor');
    expect(screen.getByRole('button', { name: /Yetkazish narxi/ })).toHaveTextContent('Bepul');
  });

  it("says that the staff's number is an agent's", async () => {
    const returned = answer<Place>('agents.place.returned');
    serve({ ...returned, work: { ...returned.work!, staff: { self: false, name: 'Dilnoza', phone: '+998935550022' } } });
    const refusal = "Joy to'liq emas.";
    server.answers['POST /places/:uuid/submit'] = { status: 422, response: { success: false, message: refusal, data: { reason: 'incomplete', missing: [{ key: 'staff_phone', label: 'Xodimning raqami RIZQIM agentiniki' }] } } };
    openApp(`/joylar/${uuid}/4`);
    await screen.findByText('Ish tartibi');
    press('Tekshirishga yuborish');
    await waitFor(() => expect(server.to('POST', '/submit')).toHaveLength(1));
    await screen.findByText(new RegExp(refusal));
    press(/Buyurtma kimga keladi/);
    expect(await screen.findByText('Bu RIZQIM agentining raqami. Xodimning raqamini yozing.')).toBeInTheDocument();
    // Not tried again with the same number
    press('Tayyor');
    press('Tekshirishga yuborish');
    expect(server.to('POST', '/submit')).toHaveLength(1);
  });

  it('sends a whole place, and says it is sent', async () => {
    const agreed = answer<Place>('agents.place.agreed');
    const menu = [1, 2, 3].map((n) => ({ key: `d${n}`, name: `Taom ${n}`, price: '10000', category_id: 1 }));
    serve({ ...agreed, menu, photo_at: agreed.created_at, work: { delivery: true, pickup: false, delivery_fee: '10000', open: '09:00', close: '22:00', staff: null } });
    openApp(`/joylar/${uuid}/4`);
    press(await screen.findByText('Buyurtma kimga keladi?').then(() => /Buyurtma kimga keladi/));
    press("Restoran egasining o'zi");
    press('Tayyor');
    server.answers['POST /places/:uuid/submit'] = placeWith('agents.place.in_review', { uuid, name: agreed.name });
    press('Tekshirishga yuborish');
    expect(await screen.findByText(`${agreed.name} yuborildi`)).toBeInTheDocument();
    expect(server.to('PUT', uuid).at(-1)!.body).toMatchObject({ work: { staff: { self: true } } });
    expect(useDrafts.getState().drafts[uuid]).toBeUndefined();
  });

  it('leads to the step of what the server would not take', async () => {
    const agreed = answer<Place>('agents.place.agreed');
    const menu = [1, 2, 3].map((n) => ({ key: `d${n}`, name: `Taom ${n}`, price: '10000', category_id: 1 }));
    server.answers[`GET /places/${uuid}`] = { ...agreed, uuid, menu, photo_at: agreed.created_at, work: { delivery: false, pickup: true, delivery_fee: null, open: '09:00', close: '22:00', staff: { self: true, name: null, phone: null } } };
    server.answers[`PUT /places/${uuid}`] = { status: 422, response: { success: false, message: 'menu.1.price...', data: { reason: 'validation', errors: { 'menu.1.price': ['...'] } } } };
    openApp(`/joylar/${uuid}/4`);
    await screen.findByText('Ish tartibi');
    edit(uuid, { menu });
    press('Tekshirishga yuborish');
    await waitFor(() => expect(at()).toBe(`/joylar/${uuid}/3`));
    expect(screen.getByRole('alert')).toHaveTextContent('"Taom 2" taomining narxi qabul qilinmadi.');
    expect(server.to('POST', '/submit')).toHaveLength(0);
  });

  it('who has gone elsewhere while it was being sent is not pulled back', async () => {
    const menu = [1, 2, 3].map((n) => ({ key: `d${n}`, name: `Taom ${n}`, price: '10000', category_id: 1 }));
    const whole = placeWith('agents.place.returned', { uuid, menu });
    server.answers[`GET /places/${uuid}`] = whole;
    server.answers['GET /today'] = 'agents.today';
    openApp(`/joylar/${uuid}/4`);
    await screen.findByText('Ish tartibi');
    // The answer comes once the agent is on another screen
    const answered = vi.mocked(fetch).getMockImplementation()!;
    const held: (() => void)[] = [];
    vi.mocked(fetch).mockImplementation(async (url, init) => {
      if (String(url).endsWith('/submit')) await new Promise<void>((done) => held.push(done));
      return answered(url, init);
    });
    server.answers['POST /places/:uuid/submit'] = placeWith('agents.place.in_review', { uuid });
    press('Tekshirishga yuborish');
    await waitFor(() => expect(fetch).toHaveBeenCalledWith(expect.stringContaining('/submit'), expect.anything()));
    act(() => screen.getAllByRole('button', { name: 'Orqaga' })[0].click());
    await waitFor(() => expect(at()).toBe(`/joylar/${uuid}/3`));
    press('Orqaga');
    press('Orqaga');
    press('Orqaga');
    await screen.findByText('Borish kerak');
    held.forEach((arrive) => arrive());
    await waitFor(() => expect(useDrafts.getState().drafts[uuid]).toBeUndefined());
    await act(() => new Promise<void>((done) => setTimeout(done, 50)));
    expect(screen.getByText('Borish kerak')).toBeInTheDocument();
  });

  it("a place the office gave to another agent is said to be so, in the middle of work", async () => {
    server.answers[`GET /places/${uuid}`] = placeWith('agents.place.draft', { uuid });
    openApp(`/joylar/${uuid}/4`);
    await screen.findByText('Ish tartibi');
    for (const way of ['GET', 'PUT']) server.answers[`${way} /places/${uuid}`] = 'agents.404.not_found';
    press(/Olib ketish/);
    expect(await screen.findByText('Ofis bu joyni boshqa agentga bergan.', {}, { timeout: 3_000 })).toBeInTheDocument();
  });

  it('a change that came too late is told of', async () => {
    serve(placeWith('agents.place.in_review'));
    openApp(`/joylar/${uuid}/yuborildi`);
    await screen.findByText(/yuborildi$/);
    act(() => useDrafts.setState({ news: { [uuid]: { what: 'late', name: 'Namuna' } } }));
    expect(screen.getByText("Oxirgi o'zgarish yuborilmadi")).toBeInTheDocument();
  });
});
