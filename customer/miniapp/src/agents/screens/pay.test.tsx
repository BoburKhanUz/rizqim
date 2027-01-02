import { act, cleanup, fireEvent, screen, waitFor, within } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { platform } from '../../platform';
import type { Pay, Place } from '../api';
import { queries } from '../data';
import { answer, fixture } from '../test/fixtures';
import { at, fill, openApp, press } from '../test/open';
import { Server } from '../test/server';

vi.mock('../../lib/telegram', async (real) => ({ ...(await real<typeof import('../../lib/telegram')>()), getInitData: vi.fn(() => 'user=1&hash=test') }));

const uuidOf = (n: number) => `0198c0de-0000-4000-8000-0000000000${n}`;
const page = () => screen.getByRole('main').textContent.replace(/\u00a0/g, ' ');
/** The pay as the server has it in one of its states, with changes. */
const payWith = (name: string, changes: Partial<Pay> = {}): Pay => ({ ...answer<Pay>(name), ...changes });

let server: Server;
beforeEach(() => {
  window.dispatchEvent(new Event('pagehide'));
  localStorage.clear();
  server = new Server({ 'GET /today': 'agents.today', 'GET /places': 'agents.places', 'GET /pay': 'agents.pay', 'GET /pay?month=2027-01': 'agents.pay.past' });
  vi.spyOn(platform, 'haptic').mockImplementation(() => {});
});
afterEach(() => {
  vi.restoreAllMocks();
  vi.unstubAllGlobals();
});

const haqim = async (pay: string | Pay, words: RegExp): Promise<string> => {
  server.answers['GET /pay'] = pay;
  openApp('/haqim');
  await screen.findAllByText(words);
  return page();
};

describe('Haqim', () => {
  it('the month so far, what comes next, and of what it is made', async () => {
    const words = await haqim('agents.pay', /1–20 fevral/);
    expect(words).toContain("50 531 so'm");
    expect(words).toContain("27-fevralda to'lanadi15-fevralgacha yozilgan haq uchun, 2 768 so'm soliq ushlangan32 851 so'm");
    expect(words).toContain('BuyurtmalardanRIZQIM komissiyasidan, 6 joy41 454');
    expect(words).toContain('Ochilgan joylar1 ta × 7 7777 777');
    expect(words).toContain("Shu oy kamida 99 999 so'mShart bajarilsa, farqini RIZQIM qo'shadi.Joy ochish2 / 8");
    expect(screen.getAllByRole('progressbar')).toHaveLength(1);
    expect(words).toContain("-1 200 so'm13-fevral, Namuna somsaxonasi. Ikki marta yozilgan haq qaytarib olindi.");
    expect(words).toContain("+2 500 so'm11-fevral. Yanvarda bitta buyurtma hisobga olinmagan edi.");
    expect(words).toContain('Javob 27-fevralgacha keladi');
    expect(words).toContain("To'g'ri, tuzatish yozdik. U haqingizda ko'rinadi.");
    expect(words).toContain("92 229 so'm6-fevral, 31-yanvargacha yozilgan haq uchun, 7 770 so'm soliq ushlanganTo'landi");
  });

  it('another month: its own numbers, and nothing of this one', async () => {
    await haqim('agents.pay', /1–20 fevral/);
    fill('Oy', '2027-01');
    await screen.findByText('1–31 yanvar');
    expect(at()).toBe('/haqim');
    expect(page()).toContain("Yanvar kamida 99 999 so'mRIZQIM 80 989 so'm farqini qo'shdi.");
    expect(page()).not.toContain("fevralda to'lanadi");
    expect(page()).not.toContain('Buyurtma kam yozilgan');
    fireEvent.click(screen.getByRole('link', { name: /^Buyurtmalardan/ }));
    await screen.findByText('Qanday hisoblanadi?');
    expect(page()).toContain('1–31 yanvar, 2 ta joydan');
  });

  it('a month that does not load leaves the way to the others', async () => {
    server.answers['GET /pay?month=2027-01'] = 'agents.404.not_found';
    await haqim('agents.pay', /1–20 fevral/);
    fill('Oy', '2027-01');
    await screen.findByRole('button', { name: 'Qayta urinish' });
    fill('Oy', '2027-02');
    expect(await screen.findByText('1–20 fevral')).toBeInTheDocument();
  });

  it('a past month without the difference says why', async () => {
    const past = payWith('agents.pay.past');
    const floor = { ...past.floor!, filled: null };
    expect(await haqim({ ...past, floor: { ...floor, needs: [{ ...floor.needs[0], have: 3 }] } }, /1–31 yanvar/)).toContain("Shart bajarilmagan, farq qo'shilmaydi.");
  });

  it('nothing set: not one digit', async () => {
    const words = await haqim('agents.pay.unset', /hali belgilanmagan/);
    expect(words).not.toMatch(/\d/);
    expect(screen.queryByText(/so'm/)).not.toBeInTheDocument();
  });

  it('one kind is not set: only its line says so', async () => {
    const words = await haqim('agents.pay.share_unset', /1–20 fevral/);
    expect(words).toContain('BuyurtmalardanHali belgilanmaganOchilgan joylar1 ta × 7 7777 777');
  });

  it('no contract: how to get one, and no numbers', async () => {
    const words = await haqim('agents.pay.no_contract', /Shartnoma kiritilmagan/);
    expect(words).toBe('Shartnoma kiritilmaganHaq yozilishi uchun ofisga yozing.');
  });

  it('a contract that ended, and one still to begin', async () => {
    expect(await haqim('agents.pay.ended', /Shartnoma 12-fevralda tugagan/)).toContain("20 276 so'm");
    const { contract } = answer<Pay>('agents.pay');
    act(() => queries.setQueryData(['pay', null], payWith('agents.pay.empty', { contract: { ...contract!, state: 'ahead', starts_on: '2027-03-04' } })));
    expect(await screen.findByText('Shartnoma 4-martdan boshlanadi')).toBeInTheDocument();
  });

  it('nothing yet', async () => {
    expect(await haqim('agents.pay.empty', /Birinchi joyingiz ochilganda/)).toContain('Ochilgan joylarHar bir joy uchun 7 777');
  });

  it('a pay-day that has passed is not promised again', async () => {
    const words = await haqim('agents.pay.late', /1–20 fevral/);
    expect(words).toContain("6-fevralda to'lanishi kerak edi, hali to'lanmagan31-yanvargacha yozilgan haq uchun, 2 768 so'm soliq ushlangan32 851 so'm");
    cleanup();
    openApp('/haqim/xato');
    expect(await screen.findByText('Javob 9 kun ichida keladi. Qolgan haqingiz kutib turmaydi.')).toBeInTheDocument();
  });

  it('what the months before left owing, before the next payment and in it', async () => {
    expect(await haqim('agents.pay.debt', /1–20 fevral/)).toContain("0 so'm");
    expect(page()).toContain("Oldingi oylardan 11 785 so'm qarzingiz qolgan. U keyingi to'lovdan ayiriladi.");
    expect(page()).not.toContain('Birinchi joyingiz');
    act(() => queries.setQueryData(['pay', null], payWith('agents.pay', { debt: '321' })));
    expect(await screen.findByText(/shu to'lovdan ayirilgan/)).toBeInTheDocument();
  });

  it('under a past month stands every payment the server gives of it, whatever its days', async () => {
    const [paid] = payWith('agents.pay.past').paid;
    expect(await haqim(payWith('agents.pay.past', { paid: [{ ...paid, from: '2027-02-01', to: '2027-02-15', tax: '0.00', paid_on: '2027-02-19' }] }), /1–31 yanvar/)).toContain("19-fevral, 15-fevralgacha yozilgan haq uchunTo'landi");
  });

  it('below zero', async () => {
    const words = await haqim('agents.pay.negative', /-8/);
    expect(words).toContain("-8 888 so'mQaytarilgan haq yozilganidan ko'p. Farqi keyingi haqingizdan olinadi.");
    expect(words).toContain('Ochilgan joylarBekor qilingan haq ayirildi-7 777');
  });

  it('a tax not known yet is not passed over; of a sole trader nothing is withheld, and one percent is said once', async () => {
    expect(await haqim('agents.pay.tax_unset', /1–20 fevral/)).toContain("27-fevralda to'lanadi15-fevralgacha yozilgan haq uchun, soliq hali ayirilmagan35 619 so'm");
    act(() => queries.setQueryData(['pay', null], answer<Pay>('agents.pay.yatt')));
    await screen.findByText('Buyurtmalardan 33,33%');
    expect(page()).not.toContain('soliq');
  });

  it('without internet keeps the last numbers and says of when they are', async () => {
    await haqim('agents.pay', /1–20 fevral/);
    server.online = false;
    act(() => void window.dispatchEvent(new Event('offline')));
    expect(await screen.findByText(/Hisob soat \d\d:\d\d dagi\./)).toBeInTheDocument();
    expect(page()).toContain("50 531 so'm");
  });

  it('a failure and the way on', async () => {
    server.answers['GET /pay'] = { status: 500, response: {} };
    openApp('/haqim');
    const again = await screen.findByRole('button', { name: 'Qayta urinish' }, { timeout: 4000 });
    server.answers['GET /pay'] = 'agents.pay';
    fireEvent.click(again);
    expect(await screen.findByText('1–20 fevral')).toBeInTheDocument();
  });
});

describe('Buyurtmalardan haq', () => {
  it("is counted by the server's percents, and the rest of the places opens", async () => {
    openApp('/haqim/joylar');
    await screen.findByText('Qanday hisoblanadi?');
    // 75 000, 12.34% of it, 33.33% of that
    expect(page()).toContain('75 000taom narxi9 255RIZQIM 12,34%3 085sizga 33,33%');
    expect(page()).toContain('Joy ochilganidan keyin 7 oy 33,33%, undan keyin 22,22%.');
    expect(page()).toContain('Namuna choyxonasi63 ta buyurtma23 456');
    expect(page()).not.toContain('Namuna fast food');
    press('Yana 1 ta joy');
    expect(page()).toContain('Namuna fast food5 ta buyurtma555');
    // Nothing came from it this month
    expect(page()).not.toContain('Namuna milliy taomlar');
  });

  it('says both of a place whose orders brought less than one given back took', async () => {
    const pay = payWith('agents.pay');
    const [first, second] = pay.places;
    server.answers['GET /pay'] = { ...pay, places: [{ ...first, orders: 1, sum: '-321' }, { ...second, orders: 0, sum: '-654' }] };
    openApp('/haqim/joylar');
    await screen.findByText('1 ta buyurtma, qaytarilgani ham bor');
    expect(screen.getByText('Qaytarilgan buyurtma')).toBeInTheDocument();
  });

  it('not set: no number', async () => {
    server.answers['GET /pay'] = 'agents.pay.unset';
    openApp('/haqim/joylar');
    await screen.findByText('Buyurtmalardan haq hali belgilanmagan.');
    expect(page()).not.toMatch(/\d/);
  });
});

describe('Xato haqida yozish', () => {
  const open = async (path = '/haqim/xato') => {
    cleanup();
    openApp(path);
    await screen.findByText("Nima noto'g'ri?");
  };
  const sent = () => server.to('POST', '/pay/disputes').map(({ body }) => body as Record<string, unknown>);

  it('asks for what is missing', async () => {
    await open();
    press('Yuborish');
    expect(screen.getAllByRole('alert').map(({ textContent }) => textContent)).toEqual(['Joyni tanlang.', "Nima noto'g'riligini tanlang."]);
    press('Boshqa');
    expect(screen.getAllByRole('alert').map(({ textContent }) => textContent)).toEqual(["Nima noto'g'riligini yozing."]);
    expect(sent()).toHaveLength(0);
  });

  it('"no internet" goes once it is back, and nothing is sent by itself', async () => {
    await open();
    fill(/Qaysi joy/, uuidOf(34));
    press('Buyurtma kam yozilgan');
    server.online = false;
    press('Yuborish');
    await screen.findByText(/Internet kelganda qayta/);
    server.online = true;
    const before = sent().length;
    act(() => void window.dispatchEvent(new Event('online')));
    await waitFor(() => expect(screen.queryByText(/Internet kelganda qayta/)).not.toBeInTheDocument());
    expect(page()).toContain('Javob 9 kun ichida keladi.');
    expect(sent()).toHaveLength(before);
  });

  it('a failed sending keeps the words and the uuid, over a restart too; other words are another message', async () => {
    await open();
    expect(page()).toContain("Javob 9 kun ichida keladi. Qolgan haqingiz kutib turmaydi, 27-fevralda to'lanadi.");
    fill(/Qaysi joy/, uuidOf(34));
    press('Buyurtma kam yozilgan');
    fill('Izoh, shart emas', "12-fevralda 6 ta bo'lgan");
    server.online = false;
    press('Yuborish');
    await screen.findByText(/Internet kelganda qayta/);
    server.online = true;
    await open();
    expect(screen.getByLabelText('Izoh, shart emas')).toHaveValue("12-fevralda 6 ta bo'lgan");
    server.answers['POST /pay/disputes'] = { status: 500, response: {} };
    press('Yuborish');
    await screen.findByText(/Serverda nosozlik/);
    press('Yuborish');
    await waitFor(() => expect(sent()).toHaveLength(2));
    await screen.findByText(/Serverda nosozlik/);
    fill('Izoh, shart emas', "12-fevralda 7 ta bo'lgan");
    server.answers['POST /pay/disputes'] = 'agents.pay_dispute';
    press('Yuborish');
    await screen.findByText('Ofisga yuborildi');
    expect(page()).toContain('Javob 27-fevralgacha keladi.');
    const [first, second, third] = sent();
    expect(first).toEqual({ uuid: first.uuid, month: '2027-02', place_uuid: uuidOf(34), kind: 'orders', text: "12-fevralda 6 ta bo'lgan" });
    expect(second).toEqual(first);
    expect(third.uuid).not.toBe(first.uuid);
    await open();
    expect(screen.getByLabelText('Izoh, shart emas')).toHaveValue('');
  });

  it('is of the month it was opened from', async () => {
    await open('/haqim/xato?oy=2027-01');
    press('Boshqa');
    fill('Izoh', "Haqim o'tgan oydagidan kam.");
    server.answers['POST /pay/disputes'] = 'agents.pay_dispute.other';
    press('Yuborish');
    await screen.findByText('Ofisga yuborildi');
    expect(page()).toContain('Ofis javobini kuting.');
    expect(sent()[0]).toMatchObject({ month: '2027-01', place_uuid: null, kind: 'other' });
  });

  it('what waits for its answer is not sent twice', async () => {
    await open();
    fill(/Qaysi joy/, uuidOf(33));
    press('Buyurtma kam yozilgan');
    expect(page()).toContain('Bu haqda yozgansizJavob 27-fevralgacha keladi.');
    expect(screen.getByRole('button', { name: 'Yuborish' })).toBeDisabled();
  });

  it('sent meanwhile from another phone: the office has it already', async () => {
    await open();
    fill(/Qaysi joy/, uuidOf(34));
    press('Ochilgan joy haqi yozilmagan');
    server.answers['POST /pay/disputes'] = 'agents.pay_dispute.409.dispute_open';
    press('Yuborish');
    expect(await screen.findByText(fixture('agents.pay_dispute.409.dispute_open').response.message)).toBeInTheDocument();
  });

  it('no days for an answer: none are promised', async () => {
    server.answers['GET /pay'] = 'agents.pay.unset';
    await open();
    expect(page()).toContain('Qolgan haqingiz kutib turmaydi.');
    expect(page()).not.toMatch(/Javob|\d/);
  });
});

describe('the pay of a place', () => {
  it.each([
    ['counting', ["17 / 44 mijoz, yana 31 kun", 'bir marta sanaladi', '19 ta', "3 210 so'm"]],
    ['earned', ["Haq yozildi: 7 777 so'm"]],
    ['missed', ['Muddat tugadi: 35 ta mijoz yetmadi']],
    ['office', ['Bu joyni ofis ochgan']],
    ['other_agent', ['Bu joyni boshqa agent ochgan']],
    ['no_contract', ['Shartnoma kiritilmagan']],
    ['unset', ['Hali belgilanmagan']],
  ])('%s', async (state, words) => {
    const place = answer<Place>(`agents.place.open.${state}`);
    server.answers['GET /places/:uuid'] = place;
    openApp(`/joylar/${place.uuid}`);
    const block = (await screen.findByText('Ochilgan joy haqi')).closest('section')!;
    for (const word of words) expect(block.textContent.replace(/\u00a0/g, ' ')).toContain(word);
    if (state === 'unset') expect(block.textContent).not.toMatch(/\d/);
  });
});

describe('Bugun', () => {
  it('has the month in short, and leads to Haqim', async () => {
    openApp('/');
    const card = await screen.findByRole('link', { name: /Fevral oyidagi haqingiz/ });
    expect(card.textContent.replace(/\u00a0/g, ' ')).toBe("Fevral oyidagi haqingiz50 531 so'mShu oyda ochilgan joy2 / 8");
    expect(within(card).getByRole('progressbar')).toHaveAttribute('aria-valuetext', '2 / 8');
    fireEvent.click(card);
    expect(await screen.findByRole('heading', { name: 'Haqim' })).toBeInTheDocument();
  });

  it.each(['agents.pay.unset', 'agents.pay.no_contract'])('has no card with %s', async (name) => {
    server.answers['GET /pay'] = name;
    openApp('/');
    await screen.findByText('Borish kerak');
    await waitFor(() => expect(server.to('GET', '/pay')).toHaveLength(1));
    expect(screen.queryByText(/haqingiz|so'm/)).not.toBeInTheDocument();
  });
});
