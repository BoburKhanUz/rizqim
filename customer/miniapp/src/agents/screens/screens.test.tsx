import { act, fireEvent, screen, waitFor } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { getInitData } from '../../lib/telegram';
import { platform } from '../../platform';
import type { Me, Place, Today } from '../api';
import { useDrafts } from '../drafts/store';
import { answer } from '../test/fixtures';
import { at, fill, openApp, press } from '../test/open';
import { placeWith, Server } from '../test/server';

vi.mock('../../lib/telegram', async (real) => ({ ...(await real<typeof import('../../lib/telegram')>()), getInitData: vi.fn(() => 'user=1&hash=test') }));

const uuidOf = (n: number) => `0198c0de-0000-4000-8000-00000000000${n}`;
const unset = (me: Me): Me => ({ ...me, texts: { min_dishes: null, pay_text: null, office_contact: null } });

let server: Server;
beforeEach(() => {
  window.dispatchEvent(new Event('pagehide'));
  localStorage.clear();
  server = new Server({ 'GET /today': 'agents.today', 'GET /places': 'agents.places' });
  vi.spyOn(platform, 'haptic').mockImplementation(() => {});
});
afterEach(() => {
  vi.restoreAllMocks();
  vi.unstubAllGlobals();
});

describe('coming in', () => {
  it.each([
    ['agents.session.403.not_invited', /Ofisdan taklif havolasini so'rang/],
    ['agents.session.403.blocked', /Ofisga murojaat qiling/],
    ['agents.404.not_found', /Hozircha yopiq/],
  ])('%s is a sentence and a button', async (name, words) => {
    server.answers['POST /session'] = name;
    openApp('/');
    expect(await screen.findByText(words)).toBeInTheDocument();
    server.answers['POST /session'] = 'agents.session';
    press('Qayta urinish');
    expect(await screen.findByText('Borish kerak')).toBeInTheDocument();
  });

  it('a launch that is too old is opened anew from the bot: trying again cannot help', async () => {
    server.answers['POST /session'] = 'agents.session.422.launch_invalid';
    openApp('/');
    expect(await screen.findByText(/botdan qayta oching/)).toBeInTheDocument();
    expect(screen.queryByRole('button')).not.toBeInTheDocument();
  });

  it('switched off in the middle of work, says it is closed', async () => {
    openApp('/');
    await screen.findByText('Borish kerak');
    for (const way of ['GET /me', 'GET /places', 'POST /session']) server.answers[way] = 'agents.404.not_found';
    fireEvent.click(screen.getByRole('link', { name: 'Joylarim' }));
    expect(await screen.findByText(/Hozircha yopiq/)).toBeInTheDocument();
  });

  it('asks for the personal consent once, and sends which text was agreed to', async () => {
    server.answers['POST /session'] = 'agents.session.needs_consent';
    openApp('/');
    const { version } = answer<{ needs_consent: { version: string } }>('agents.session.needs_consent').needs_consent;
    await screen.findByText("Shaxsiy ma'lumotlaringiz");
    expect(server.to('GET', '/me')).toHaveLength(0);
    server.answers['POST /session'] = 'agents.session';
    press('Roziman, davom etish');
    await screen.findByText('Borish kerak');
    expect(server.to('POST', '/session')[1].body).toMatchObject({ accept: version });
  });

  it('in a browser leads to the bot', async () => {
    vi.mocked(getInitData).mockReturnValueOnce('');
    const open = vi.spyOn(platform, 'openExternal').mockImplementation(() => {});
    openApp('/');
    await screen.findByText(/Telegram ichida ochiladi/);
    press('Telegram orqali kirish');
    expect(open).toHaveBeenCalledWith('https://t.me/RizqimAgentBot');
    expect(server.sent).toHaveLength(0);
  });

  it('without internet says so and waits', async () => {
    server.online = false;
    openApp('/');
    expect(await screen.findByText(/Internet yo'q/)).toBeInTheDocument();
    server.online = true;
    window.dispatchEvent(new Event('online'));
    expect(await screen.findByText('Borish kerak')).toBeInTheDocument();
  });
});

describe('Bugun', () => {
  it('shows a given application of the site, and no money', async () => {
    openApp('/');
    expect(await screen.findByText("Saytdan ariza, bugun bog'laning")).toBeInTheDocument();
    expect(screen.queryByText(/so'm/)).not.toBeInTheDocument();
    expect(screen.getAllByRole('navigation')[0]).toHaveTextContent('BugunJoylarimHaqimYordam');
  });
});

describe('Bugun, after a call and after a move', () => {
  it('goes on from "Bog\'landim"', async () => {
    const today = answer<Today>('agents.today');
    const lead = today.go.find(({ place }) => place.step === 'lead')!;
    server.answers['GET /today'] = { ...today, go: [{ ...lead, place: { ...lead.place, contacted: true } }] };
    openApp('/');
    expect(await screen.findByText("Bog'landingiz, endi joyga boring")).toBeInTheDocument();
    expect(screen.queryByText(/bugun bog'laning/)).not.toBeInTheDocument();
  });

  it('the first of the list knows it from the place itself', async () => {
    const today = answer<Today>('agents.today');
    server.answers['GET /today'] = { ...today, go: today.go.filter(({ place }) => place.step === 'lead') };
    server.answers['GET /places/:uuid'] = placeWith('agents.place.lead', { contacted: true });
    openApp('/');
    expect(await screen.findByText("Bog'landingiz, endi joyga boring")).toBeInTheDocument();
  });

  it('names a place that is no longer theirs', async () => {
    openApp('/');
    await screen.findByText('Borish kerak');
    act(() => useDrafts.setState({ news: { x: { what: 'gone', name: 'Choyxona Namuna' } } }));
    expect(screen.getByText('Choyxona Namuna endi sizda emas')).toBeInTheDocument();
  });
});

describe('Yangi joy', () => {
  it('shows the alike, and begins a place under the typed name', async () => {
    server.answers['GET /similar'] = 'agents.similar';
    openApp('/yangi');
    fill(await screen.findByLabelText('Joyning nomi').then(() => 'Joyning nomi'), 'Namuna osh');
    expect(await screen.findByText('Ulangan')).toBeInTheDocument();
    press('Boshqa joy, davom etish');
    await screen.findByText('Joy haqida');
    expect(at()).toMatch(/^\/joylar\/[0-9a-f-]{36}\/1$/);
    expect(screen.getByRole('heading', { level: 1 })).toHaveTextContent('Namuna osh');
  });
});

describe('a place', () => {
  const open = (n: number, place: object) => {
    server.answers['GET /places/:uuid'] = place;
    openApp(`/joylar/${uuidOf(n)}`);
  };

  it('from the site: "Bog\'landim" first, then its data', async () => {
    open(2, placeWith('agents.place.lead'));
    await screen.findByText("Saytdan ariza, bugun bog'laning");
    server.answers['POST /places/:uuid/contacted'] = placeWith('agents.place.lead', { contacted: true });
    press("Bog'landim");
    expect(await screen.findByRole('link', { name: "Ma'lumotini to'ldirish" })).toBeInTheDocument();
  });

  it('works with a short menu: who adds the dishes is said, by the office\'s number', async () => {
    const { texts } = answer<Me>('agents.me');
    open(7, placeWith('agents.place.open', { menu: [] }));
    expect(await screen.findByText('Menyuda 0 ta taom')).toBeInTheDocument();
    expect(screen.getByText(`Kamida ${texts.min_dishes} ta bo'lsin. Restoran egasi taomni Hamkor panelida qo'shadi.`)).toBeInTheDocument();
  });

  it('is given up only with a reason', async () => {
    open(1, placeWith('agents.place.draft'));
    await screen.findByText('Tarix');
    press('Bu joydan voz kechish');
    press('Voz kechish');
    expect(await screen.findByRole('alert')).toHaveTextContent('Sababini yozing.');
    server.answers['POST /places/:uuid/give-up'] = 'agents.give_up';
    fill('Sababi', 'Fikridan qaytdi');
    press('Voz kechish');
    await waitFor(() => expect(at()).toBe('/joylar'));
    expect(server.to('POST', '/give-up')[0].body).toEqual({ reason: 'Fikridan qaytdi' });
  });

  it('the office has approved is not given up: there is no button for it', async () => {
    open(6, placeWith('agents.place.approved'));
    await screen.findByText('Tarix');
    expect(screen.queryByRole('button', { name: 'Bu joydan voz kechish' })).not.toBeInTheDocument();
  });

  it('with an order that got through says just that, not how loud a phone is', async () => {
    server.answers['GET /places/:uuid'] = answer<Place>('agents.place.approved.ready');
    openApp(`/joylar/${uuidOf(6)}/ochish`);
    await screen.findByText('Joyni ochamiz');
    expect(screen.getByText('Buyurtma xodimga yetib boradi')).toBeInTheDocument();
  });

  it('is opened when all four are done, once', async () => {
    const approved = answer<Place>('agents.place.approved.ready');
    server.answers['GET /places/:uuid'] = approved;
    server.answers['POST /places/:uuid/open'] = 'agents.open.422.checks_missing';
    openApp(`/joylar/${uuidOf(6)}/ochish`);
    await screen.findByText('Joyni ochamiz');
    press('Joyni ochish');
    expect(await screen.findByText(/Ochishdan oldin hamma tekshiruv tugashi kerak/)).toBeInTheDocument();
    server.answers['POST /places/:uuid/open'] = placeWith('agents.place.open', { uuid: uuidOf(6) });
    press('Joyni ochish');
    expect(await screen.findByText("Endi mijozlarga ko'rinadi va buyurtma qabul qiladi.")).toBeInTheDocument();
    const [first, second] = server.to('POST', '/open');
    expect(first.key).toBe(second.key);
  });
});

it('the office is called the office in the help too', async () => {
  openApp('/yordam');
  expect(await screen.findByRole('button', { name: 'Ofisga yozish' })).toBeInTheDocument();
});

describe('what the office has not set is not there', () => {
  it('pay, contact and the least of dishes', async () => {
    server.answers['GET /me'] = unset(answer<Me>('agents.me'));
    openApp('/yordam');
    await screen.findByText("Ko'p so'raladi");
    expect(screen.queryByText('Haqim qachon yoziladi?')).not.toBeInTheDocument();
    expect(screen.queryByRole('button', { name: /^Ofisga/ })).not.toBeInTheDocument();
    expect(screen.queryByText(/[Mm]uddat|bizga yozing/)).not.toBeInTheDocument();
  });

  it('the sum starts empty and counts with the server\'s commission', async () => {
    const me = answer<Me>('agents.me');
    server.answers['GET /me'] = { ...me, commission: { ...me.commission, own_delivery: '20.00' } };
    openApp('/yordam/hisob');
    await screen.findByText('Sizga bir oyda qoladi');
    expect(screen.getByRole('group', { name: 'Kuniga nechta buyurtma' })).toHaveTextContent('0');
    press("Kuniga nechta buyurtma: ko'paytirish");
    press("Bitta buyurtma o'rtacha: ko'paytirish");
    // 1 order of 5 000 a day, 30 days, less 20%
    expect(screen.getByText(/^120\s000 so'm$/)).toBeInTheDocument();
    expect(screen.getByText('RIZQIM 20%')).toBeInTheDocument();
  });
});
