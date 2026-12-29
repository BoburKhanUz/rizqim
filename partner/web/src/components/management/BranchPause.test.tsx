import { act, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import type { Language } from '@/i18n';
import { setSession } from '@/lib/session/client';
import { json, mockFetch, renderPage } from '@/test/helpers';
import { FakePartner } from '../../../../../packages/ts/staff/src/test/fakePartner';
import { partnerFixture } from '../../../../../packages/ts/staff/src/test/partnerFixtures';
import { BranchesView } from './BranchesView';
import { LOCATIONS, makeBranch, ok, permissions, signIn } from './testSupport';

vi.mock('next/navigation', () => ({ useRouter: () => ({ replace: vi.fn(), refresh: vi.fn() }) }));

beforeEach(signIn);
afterEach(() => {
  setSession(null);
  vi.useRealTimers();
});

const BRANCHES = '/api/v1/owner/branches';
const KEYS = ['orders.manage', 'branches.manage', 'settings.manage'];

// The branch page over the fake server. `after`: once the server has done its work (a lost answer)
function open({ on = true, keys = KEYS, language = 'uz' as Language, branches = [makeBranch(), makeBranch({ id: 2, name: 'Sutkalik', working_hours: { open: null, close: null, all_day: true, overnight: false, timezone: 'Asia/Tashkent' } })] } = {}) {
  const fake = new FakePartner(partnerFixture);
  fake.on = on;
  // 13:00 on the wall of the branch, another year on this machine
  fake.setTime('2027-01-15T08:00:00.000Z');
  fake.premises = branches;
  const world: { after: (key: string) => Response | Promise<Response> | undefined } = { after: () => undefined };
  const person = { id: 7, name: 'Aziz', role: 'owner', permissions: keys, branchId: null };
  const answer = async (request: Request) => {
    const path = new URL(request.url).pathname;
    const text = await request.text();
    const body = text === '' ? null : JSON.parse(text);
    const reply = fake.handle({ method: request.method, path: path.replace('/api', ''), query: {}, body }, person);
    let response: Response;
    if (reply) response = json(reply.body, reply.status);
    else if (request.method === 'PATCH') {
      const branch = fake.premises.find((one) => path.endsWith(`/${one.id}`))!;
      fake.changeBranch(branch, body);
      response = ok(fake.shownBranch(branch));
    } else response = ok(fake.premises.map((branch) => fake.shownBranch(branch)));
    return world.after(`${request.method} ${path}`) ?? response;
  };
  const { calls } = mockFetch({
    'GET /api/v1/me/permissions': () => permissions(keys),
    'GET /api/v1/locations': () => ok(LOCATIONS),
    [`GET ${BRANCHES}`]: answer,
    'GET /api/v1/staff/alerts': answer,
    ...Object.fromEntries([1, 2].flatMap((id) => [`PATCH ${BRANCHES}/${id}`, `POST ${BRANCHES}/${id}/pause`, `DELETE ${BRANCHES}/${id}/pause`].map((key) => [key, answer]))),
  });
  renderPage(<BranchesView />, language);
  const asked = () => calls.map((call) => `${call.method} ${new URL(call.url).pathname}`);
  return Object.assign(world, { fake, calls, asked, markaz: fake.premises[0]! });
}

const card = async (name = 'Markaz') => within((await screen.findByRole('heading', { name })).closest('li') as HTMLElement);
const startButton = async (name = 'Markaz') => (await card(name)).findByRole('button', { name: `${name}: pauza qo'yish` });
const dialog = async () => within(await screen.findByRole('dialog'));
const openDialog = async (name = 'Markaz') => {
  await userEvent.click(await startButton(name));
  return dialog();
};
const pauseFor = async (length: string) => {
  const ask = await openDialog();
  await userEvent.click(ask.getByRole('radio', { name: length }));
  await userEvent.click(ask.getByRole('button', { name: "Pauza qo'yish" }));
};

describe('a pause on the branch page', () => {
  it('is started for the chosen time, and its end is said by the clock of the branch and of the server', async () => {
    const { calls, markaz } = open();
    await pauseFor('1 soat');
    await waitFor(() => expect(screen.queryByRole('dialog')).not.toBeInTheDocument());
    expect(await calls.find((call) => call.method === 'POST')!.json()).toEqual({ minutes: 60 });
    const branch = await card();
    expect(await branch.findByText('14:00 gacha pauza')).toBeInTheDocument();
    expect(branch.getByText('1 soat qoldi')).toBeInTheDocument();
    expect(branch.getByText('Pauzada')).toBeInTheDocument();
    expect(branch.queryByText('Vaqtincha yopiq')).not.toBeInTheDocument();
    expect(screen.getByRole('status')).toHaveTextContent('Markaz: 14:00 gacha pauza.');
    expect(markaz.status).toBe('temporarily_closed');
  });

  it('offers the four lengths and the closing time, which a branch without one is not offered', async () => {
    open();
    const names = (ask: Awaited<ReturnType<typeof dialog>>) => ask.getAllByRole('radio').map((radio) => (radio as HTMLInputElement).labels![0]!.textContent);
    const ask = await openDialog();
    expect(names(ask)).toEqual(['15 daqiqa', '30 daqiqa', '1 soat', '2 soat', 'Filial yopilguncha (22:00)']);
    // As in the other dialogs: named, focused inside, closed by Escape, and the focus goes back
    expect(screen.getByRole('dialog', { name: 'Markaz: pauza (band)' })).toContainElement(document.activeElement as HTMLElement);
    expect(ask.getByRole('group', { name: 'Qancha vaqtga' })).toBeInTheDocument();
    await userEvent.keyboard('{Escape}');
    expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
    expect(await startButton()).toHaveFocus();
    expect(names(await openDialog('Sutkalik'))).toEqual(['15 daqiqa', '30 daqiqa', '1 soat', '2 soat']);
  });

  it('is started with the keyboard alone', async () => {
    const { calls } = open();
    (await startButton()).focus();
    await userEvent.keyboard('{Enter}');
    await dialog();
    await userEvent.keyboard('{ArrowDown}{ArrowDown}{ArrowDown}{Enter}');
    await waitFor(() => expect(screen.queryByRole('dialog')).not.toBeInTheDocument());
    expect(await calls.find((call) => call.method === 'POST')!.json()).toEqual({ until_close: true });
    expect(await (await card()).findByText('22:00 gacha pauza')).toBeInTheDocument();
    expect(document.activeElement).toHaveAccessibleName("Markaz: vaqtni o'zgartirish");
  });

  it('is given another end', async () => {
    const { markaz } = open();
    await pauseFor('2 soat');
    await userEvent.click(await (await card()).findByRole('button', { name: "Markaz: vaqtni o'zgartirish" }));
    const ask = await dialog();
    expect(ask.getByText(/oldingisining o'rniga o'tadi/)).toBeInTheDocument();
    await userEvent.click(ask.getByRole('radio', { name: '15 daqiqa' }));
    await userEvent.click(ask.getByRole('button', { name: "Vaqtni o'zgartirish" }));
    expect(await (await card()).findByText('13:15 gacha pauza')).toBeInTheDocument();
    expect(markaz.pause?.until).toMatch(/T08:15/);
  });

  it('is ended with one press, and the focus stays in the card', async () => {
    const { markaz, asked } = open();
    await pauseFor('30 daqiqa');
    await userEvent.dblClick(await (await card()).findByRole('button', { name: 'Markaz: hozir ochish' }));
    await waitFor(() => expect(screen.getByRole('status')).toHaveTextContent('Markaz ochildi, buyurtma qabul qiladi.'));
    expect((await card()).queryByText(/gacha pauza/)).not.toBeInTheDocument();
    expect(markaz.status).toBe('active');
    expect(await startButton()).toHaveFocus();
    expect(asked().filter((key) => key.startsWith('DELETE'))).toHaveLength(1);
    // Every spot is the same one here, and a press on it does nothing for a moment
    await new Promise((resolve) => setTimeout(resolve, 650));
  });

  it('says that it opens now when the time is over at the server', async () => {
    const { fake, markaz } = open();
    markaz.status = 'temporarily_closed';
    markaz.pause = { until: '2027-01-15T07:59:30.000Z' };
    expect(await (await card()).findByText('Pauza tugadi, hozir ochiladi')).toBeInTheDocument();
    expect(fake.time()).toMatch(/^2027/);
  });

  it('that ends by itself leaves the page by itself', async () => {
    vi.useFakeTimers({ shouldAdvanceTime: true });
    const { fake, markaz } = open();
    markaz.status = 'temporarily_closed';
    markaz.pause = { until: '2027-01-15T08:00:10.000Z' };
    const branch = await card();
    expect(await branch.findByText('13:00 gacha pauza')).toBeInTheDocument();
    fake.setTime('2027-01-15T08:01:00.000Z');
    fake.endPauses();
    await act(async () => void (await vi.advanceTimersByTimeAsync(21_000)));
    expect(branch.queryByText('13:00 gacha pauza')).not.toBeInTheDocument();
    expect(branch.getByText('Hozir ochiq')).toBeInTheDocument();
  });
});

describe('a pause that cannot be', () => {
  it('says why in the language of the page, in the dialog, and shows the branch as it is now', async () => {
    const { markaz } = open({ language: 'ru' });
    await userEvent.click(await (await card()).findByRole('button', { name: 'Markaz: поставить на паузу' }));
    markaz.status = 'temporarily_closed';
    const ask = await dialog();
    await userEvent.click(ask.getByRole('button', { name: 'Поставить на паузу' }));
    expect(await ask.findByRole('alert')).toHaveTextContent('Филиал закрыт вручную, поставить на паузу нельзя.');
    await waitFor(() => expect(ask.getByRole('button', { name: 'Поставить на паузу' })).toBeDisabled());
    await userEvent.keyboard('{Escape}');
    expect((await card()).getByText('Временно закрыт')).toBeInTheDocument();
    expect((await card()).queryByRole('button', { name: /паузу/ })).not.toBeInTheDocument();
  });

  it('until the closing, outside the working hours, asks for minutes', async () => {
    open({ branches: [makeBranch({ working_hours: { open: '18:00', close: '03:00', all_day: false, overnight: true, timezone: 'Asia/Tashkent' }, is_open_now: false })] });
    await pauseFor('Filial yopilguncha (03:00)');
    const ask = await dialog();
    expect(await ask.findByRole('alert')).toHaveTextContent('Filial hozir ish vaqtida emas. Daqiqani tanlang.');
    await userEvent.click(ask.getByRole('radio', { name: '15 daqiqa' }));
    expect(ask.queryByRole('alert')).not.toBeInTheDocument();
    await userEvent.click(ask.getByRole('button', { name: "Pauza qo'yish" }));
    expect(await (await card()).findByText('13:15 gacha pauza')).toBeInTheDocument();
  });
});

describe('an answer that never came', () => {
  const lost = () => Promise.reject(new TypeError('network'));

  it('is made up for by reading the branch: it is paused', async () => {
    const server = open();
    server.after = (key) => (key.startsWith('POST') ? lost() : undefined);
    await pauseFor('30 daqiqa');
    await waitFor(() => expect(screen.getByRole('status')).toHaveTextContent("Javob kelmadi, holat qayta o'qildi. Markaz: 13:30 gacha pauza."));
    expect((await card()).getByText('13:30 gacha pauza')).toBeInTheDocument();
  });

  it('says that the branch is still paused, or that nobody knows', async () => {
    const server = open();
    await pauseFor('30 daqiqa');
    const end = async () => {
      (await (await card()).findByRole('button', { name: 'Markaz: hozir ochish' })).focus();
      await userEvent.keyboard('{Enter}');
    };
    server.after = (key) => {
      if (!key.startsWith('DELETE')) return undefined;
      server.fake.handle({ method: 'POST', path: '/v1/owner/branches/1/pause', query: {}, body: { minutes: 30 } }, { id: 7, name: 'Aziz', role: 'owner', permissions: KEYS, branchId: null });
      return lost();
    };
    await end();
    expect(await (await card()).findByRole('alert')).toHaveTextContent(/13:30 gacha pauza\. Kerak bo'lsa, yana bosing\./);
    // What was said goes with the state it was said of
    server.fake.changeBranch(server.markaz, { status: 'active' });
    await userEvent.click(await (await card()).findByRole('button', { name: "Markaz: vaqtni o'zgartirish" }));
    server.after = () => undefined;
    await userEvent.click((await dialog()).getByRole('button', { name: "Vaqtni o'zgartirish" }));
    await waitFor(() => expect(screen.queryByRole('dialog')).not.toBeInTheDocument());
    server.after = lost;
    await end();
    // The list could not be read either: the page does not go on showing what it held
    expect(await screen.findByRole('button', { name: /Qayta/ })).toBeInTheDocument();
    expect(screen.queryByText('13:30 gacha pauza')).not.toBeInTheDocument();
  });
});

describe('a status changed by hand', () => {
  it('meanwhile by a colleague: opening says so, until the branch is open again', async () => {
    const { fake, markaz } = open();
    await pauseFor('30 daqiqa');
    const branch = await card();
    fake.changeBranch(markaz, { status: 'temporarily_closed' });
    delete markaz.pause;
    await userEvent.click(await branch.findByRole('button', { name: 'Markaz: hozir ochish' }));
    expect(await branch.findByRole('alert')).toHaveTextContent("filial qo'lda yopilgan");
    expect(branch.queryByRole('button', { name: /pauza|ochish/ })).not.toBeInTheDocument();
    await new Promise((resolve) => setTimeout(resolve, 650));
    await userEvent.click(branch.getByRole('button', { name: 'Markaz: tahrirlash' }));
    const form = await dialog();
    await userEvent.selectOptions(form.getByLabelText('Holati'), 'Faol');
    await userEvent.click(form.getByRole('button', { name: 'Saqlash' }));
    expect(await branch.findByText('Hozir ochiq')).toBeInTheDocument();
    expect(branch.queryByRole('alert')).not.toBeInTheDocument();
  });

  it('says "Vaqtincha yopiq" of a paused branch: the pause ends and the branch stays closed; untouched, nothing is sent', async () => {
    const { calls, markaz } = open();
    await pauseFor('30 daqiqa');
    await userEvent.click(await (await card()).findByRole('button', { name: 'Markaz: tahrirlash' }));
    let form = await dialog();
    expect(form.getByLabelText('Holati')).toHaveDisplayValue('Pauzada');
    await userEvent.type(form.getByLabelText('Nomi'), ' 2');
    await userEvent.click(form.getByRole('button', { name: 'Saqlash' }));
    await waitFor(() => expect(screen.queryByRole('dialog')).not.toBeInTheDocument());
    expect(markaz.pause).toBeDefined();
    await userEvent.click(await (await card('Markaz 2')).findByRole('button', { name: 'Markaz 2: tahrirlash' }));
    form = await dialog();
    await userEvent.selectOptions(form.getByLabelText('Holati'), 'Vaqtincha yopiq');
    await userEvent.click(form.getByRole('button', { name: 'Saqlash' }));
    await waitFor(() => expect(screen.queryByRole('dialog')).not.toBeInTheDocument());
    const sent = await Promise.all(calls.filter((call) => call.method === 'PATCH').map((call) => call.json()));
    expect(sent).toEqual([{ name: 'Markaz 2' }, { status: 'temporarily_closed' }]);
    const branch = await card('Markaz 2');
    expect(branch.getByText('Vaqtincha yopiq')).toBeInTheDocument();
    expect(branch.queryByText(/gacha pauza/)).not.toBeInTheDocument();
    expect(markaz).toMatchObject({ status: 'temporarily_closed' });
  });

  it('ends the pause: the form says so before, and the page does not show the old one after', async () => {
    const server = open();
    await pauseFor('30 daqiqa');
    await userEvent.click(await (await card()).findByRole('button', { name: 'Markaz: tahrirlash' }));
    const form = await dialog();
    expect(form.getByText(/Filial 13:30 gacha pauzada\. Holatni o'zgartirsangiz, pauza tugaydi/)).toBeInTheDocument();
    // The lists are not read again in time: the answer of the change is enough
    server.after = (key) => (key === `GET ${BRANCHES}` ? new Promise(() => {}) : undefined);
    await userEvent.selectOptions(form.getByLabelText('Holati'), 'Faol emas');
    await userEvent.click(form.getByRole('button', { name: 'Saqlash' }));
    await waitFor(() => expect(screen.queryByRole('dialog')).not.toBeInTheDocument());
    const branch = await card();
    expect(branch.getByText('Faol emas')).toBeInTheDocument();
    expect(branch.queryByText(/gacha pauza/)).not.toBeInTheDocument();
    expect(branch.queryByRole('button', { name: /pauza|ochish/ })).not.toBeInTheDocument();
  });
});

describe('who sees what', () => {
  it('without branches.manage: the pause and its end, no buttons', async () => {
    const { markaz } = open({ keys: ['settings.manage'] });
    markaz.status = 'temporarily_closed';
    markaz.pause = { until: '2027-01-15T08:30:00.000Z' };
    const branch = await card();
    expect(await branch.findByText('13:30 gacha pauza')).toBeInTheDocument();
    expect(branch.queryByRole('button', { name: /pauza|vaqtni|ochish/ })).not.toBeInTheDocument();
    // The time at the server is not known to them, and this machine's says nothing
    expect(branch.queryByText(/qoldi|ochiladi/)).not.toBeInTheDocument();
  });

  it('a store without the partner app: nothing, and nothing is asked', async () => {
    const { asked, markaz } = open({ on: false });
    markaz.status = 'temporarily_closed';
    const branch = await card();
    await branch.findByRole('button', { name: 'Markaz: tahrirlash' });
    expect(branch.getByText('Vaqtincha yopiq')).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: /pauza/ })).not.toBeInTheDocument();
    expect(asked().sort()).toEqual(['GET /api/v1/me/permissions', `GET ${BRANCHES}`]);
  });
});
