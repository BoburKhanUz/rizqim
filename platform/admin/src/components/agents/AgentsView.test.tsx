import { readFileSync } from 'node:fs';
import { join } from 'node:path';
import { act, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import type { AgentList, PlaceQueuePage, PlaceReview } from '@/lib/api/agents';
import { DEFAULT_MAP_CONFIG } from '@/lib/map';
import { json, meBody, mockFetch, refusal, renderPage } from '@/test/helpers';
import { AgentsView } from './AgentsView';

// Leaflet's own part is tested with the partner panel
vi.mock('./PlaceMap', () => ({ PlaceMap: ({ lat, lng }: { lat: number; lng: number }) => <div data-testid="map">{`${lat},${lng}`}</div> }));

// Next renders again when the address is changed by history.pushState; so does this
vi.mock('next/navigation', async () => {
  const { useSyncExternalStore } = await import('react');
  const listeners = new Set<() => void>();
  for (const name of ['pushState', 'replaceState'] as const) {
    const original = window.history[name].bind(window.history);
    window.history[name] = (...args: Parameters<History['pushState']>) => {
      original(...args);
      listeners.forEach((listener) => listener());
    };
  }
  window.addEventListener('popstate', () => listeners.forEach((listener) => listener()));
  return {
    useSearchParams: () =>
      new URLSearchParams(
        useSyncExternalStore(
          (listener) => (listeners.add(listener), () => listeners.delete(listener)),
          () => window.location.search,
        ),
      ),
  };
});

// The server's own answers: backend tests hold the fixtures to it
const fixture = (name: string): { status: number; response: { data: unknown; message: string } } => JSON.parse(readFileSync(join(process.cwd(), `../../packages/api-spec/fixtures/agents/admin.${name}.json`), 'utf8'));
const say = (name: string) => () => {
  const { status, response } = fixture(name);
  return json(response, status);
};
const dataOf = <T,>(name: string) => fixture(name).response.data as T;
const withData = (name: string, data: unknown) => () => json({ ...fixture(name).response, data });

const SALES = ['agents.view', 'agents.manage', 'stores.view', 'stores.manage'].map((name) => `admin.${name}`);
const UUID = '0198c0de-0000-4000-8000-000000000004';
const WARNED = '0198c0de-0000-4000-8000-000000000009';
const photo = () => new Response(new Uint8Array([255, 216]), { status: 200, headers: { 'Content-Type': 'image/jpeg' } });

function setup(routes: Parameters<typeof mockFetch>[0] = {}, { permissions = SALES, on = true } = {}) {
  const mocks = mockFetch({
    'GET /auth/me': () => json(meBody({ permissions, ...(on && { agents: true }) })),
    'GET /agents': say('agents'),
    'GET /agent-places': say('agent_places.check'),
    [`GET /agent-places/${UUID}`]: say('agent_place'),
    [`GET /agent-places/${WARNED}`]: say('agent_place.warnings'),
    [`GET /agent-places/${UUID}/photo/outside`]: photo,
    [`GET /agent-places/${UUID}/photo/stand`]: photo,
    [`GET /agent-places/${WARNED}/photo/outside`]: photo,
    ...routes,
  });
  renderPage(<AgentsView tiles={DEFAULT_MAP_CONFIG} />);
  return { ...mocks, user: userEvent.setup() };
}

beforeEach(() => {
  window.history.replaceState(null, '', '/agents');
  window.scrollTo = vi.fn();
  vi.stubGlobal('URL', Object.assign(URL, { createObjectURL: vi.fn(() => 'blob:photo'), revokeObjectURL: vi.fn() }));
});

describe('AgentsView', () => {
  it('asks the server nothing while agents are off', async () => {
    const { callsTo } = setup({}, { on: false });
    expect(await screen.findByText("Bu amal uchun ruxsatingiz yo'q.")).toBeInTheDocument();
    expect(callsTo('GET', '/agents')).toHaveLength(0);
  });

  it('shows what the agents have brought together and each of them', async () => {
    setup();
    const list = await screen.findByRole('list', { name: 'Agentlar' });
    const rows = within(list).getAllByRole('button');
    expect(rows.map((row) => row.textContent)).toEqual([
      expect.stringMatching(/^Sardor NamunayevChilonzor tumaniShu oyda ochgan 1Jami joy 8Ulanmoqda 5Ochilgan 1Ishlayapti$/),
      expect.stringContaining('Taklif yuborilgan'),
      expect.stringContaining('Bloklangan'),
    ]);
    expect(screen.getByRole('heading', { name: 'Ochilgan joylar' }).parentElement).toHaveTextContent('2Shu oyda 1 ta');
    expect(screen.getByRole('heading', { name: 'Ulanayotgan joylar' }).parentElement).toHaveTextContent('62 tasi tekshiruvda');
    expect(screen.getByRole('tab', { name: 'Yangi joylar (2)' })).toBeInTheDocument();
  });

  it('changes nothing for who may only look', async () => {
    const { user } = setup({}, { permissions: ['admin.agents.view'] });
    await user.click(await screen.findByRole('button', { name: /^Sardor/ }));
    expect(within(screen.getByRole('dialog')).getAllByRole('button').map((button) => button.getAttribute('aria-label') ?? button.textContent)).toEqual(['Yopish']);
    await user.click(within(screen.getByRole('dialog')).getByRole('button', { name: 'Yopish' }));
    expect(screen.queryByRole('button', { name: 'Agent taklif qilish' })).not.toBeInTheDocument();
    await user.click(screen.getByRole('tab', { name: /Yangi joylar/ }));
    await user.click(await screen.findByRole('button', { name: /^Namuna kafesi/ }));
    await screen.findByRole('list', { name: 'Tekshiruv' });
    expect(screen.queryByRole('button', { name: /tasdiqlash|Agentga qaytarish/ })).not.toBeInTheDocument();
    expect(screen.queryByRole('link', { name: 'Arizasini ochish' })).not.toBeInTheDocument();
  });

  it('invites an agent and shows the one-time link once', async () => {
    let times = 0;
    const { user, callsTo } = setup({ 'GET /agents': say('agents.empty'), 'POST /agents': () => (++times === 1 ? say('agents_invited.409.agent_exists')() : say('agents_invited')()) });
    await user.click(await screen.findByRole('button', { name: 'Agent taklif qilish' }));
    const dialog = screen.getByRole('dialog', { name: 'Agent taklif qilish' });
    const send = within(dialog).getByRole('button', { name: 'Taklif yuborish' });
    await user.type(within(dialog).getByLabelText('Ism familiya'), 'Malika Namunayeva');
    await user.type(within(dialog).getByLabelText('Telefon'), '935550033');
    await user.selectOptions(within(dialog).getByLabelText('Viloyat'), 'Toshkent shahri');
    await user.click(send);
    expect(await within(dialog).findByText(fixture('agents_invited.409.agent_exists').response.message)).toBeInTheDocument();
    await user.selectOptions(within(dialog).getByLabelText('Tuman'), 'Yunusobod tumani');
    await user.click(send);

    const link = await screen.findByRole('dialog', { name: 'Taklif havolasi' });
    expect(within(link).getByDisplayValue(dataOf<{ invite_link: string }>('agents_invited').invite_link)).toBeInTheDocument();
    expect(within(link).queryByRole('alert')).not.toBeInTheDocument();
    expect(link).toHaveTextContent("Malika Namunayeva telefoniga SMS bilan yuborildi. U faqat hozir ko'rsatiladi");
    expect(callsTo('POST', '/agents').map((call) => call.body)).toEqual([
      { name: 'Malika Namunayeva', phone: '+998935550033', region_id: 1, district_id: null },
      { name: 'Malika Namunayeva', phone: '+998935550033', region_id: 1, district_id: 12 },
    ]);
  });

  it('warns when the SMS did not go, and copies the link to pass on by hand', async () => {
    const { user } = setup({ 'POST /agents/8/invite': withData('agents_invited_again', { ...dataOf<object>('agents_invited_again'), sms_sent: false }) });
    await user.click(await screen.findByRole('button', { name: /^Malika/ }));
    await user.click(screen.getByRole('button', { name: 'Yangi havola yuborish' }));
    const link = await screen.findByRole('dialog', { name: 'Taklif havolasi' });
    expect(within(link).getAllByRole('alert')[0]).toHaveTextContent("SMS yuborilmadi. Havoladan nusxa olib, Malika Namunayeva ga o'zingiz yuboring.");
    expect(link).not.toHaveTextContent('SMS bilan yuborildi');
    expect(link).toHaveTextContent('Bu raqam restoran egasi yoki xodimining hisobida bor.');
    await user.click(within(link).getByRole('button', { name: 'Havoladan nusxa olish' }));
    expect(await window.navigator.clipboard.readText()).toBe(dataOf<{ invite_link: string }>('agents_invited_again').invite_link);
    expect(await within(link).findByText('Nusxa olindi')).toBeInTheDocument();
  });

  it("says the server's sentence when the agent was blocked meanwhile, and then offers the way back", async () => {
    const list = dataOf<AgentList>('agents');
    let blocked = false;
    const { user } = setup({
      'GET /agents': () => json({ success: true, message: '', data: { ...list, agents: list.agents.map((agent) => (agent.id === 8 && blocked ? { ...agent, state: 'blocked', state_label: 'Bloklangan' } : agent)) } }),
      'POST /agents/8/invite': () => {
        blocked = true;
        return refusal(409, 'Bu agent bloklangan. Avval blokdan chiqaring.', { reason: 'blocked' });
      },
    });
    await user.click(await screen.findByRole('button', { name: /^Malika/ }));
    await user.click(screen.getByRole('button', { name: 'Yangi havola yuborish' }));
    expect(await screen.findByText('Bu agent bloklangan. Avval blokdan chiqaring.')).toBeInTheDocument();
    expect(await screen.findByRole('button', { name: 'Blokdan chiqarish' })).toBeInTheDocument();
  });

  it('blocks with a reason; moves the places of a blocked one; lets them in again by a new link', async () => {
    const { user, callsTo } = setup({ 'POST /agents/7/block': say('agents_blocked'), 'POST /agents/9/move-places': say('agents_moved'), 'POST /agents/9/unblock': say('agents_unblocked') });
    await user.click(await screen.findByRole('button', { name: /^Sardor/ }));
    await user.click(screen.getByRole('button', { name: 'Bloklash' }));
    const block = screen.getByRole('dialog', { name: 'Bloklash: Sardor Namunayev' });
    await user.type(within(block).getByLabelText('Sabab'), 'Ishdan ketdi');
    await user.click(within(block).getByRole('button', { name: 'Bloklash' }));
    expect(await screen.findByText('Agent bloklandi.')).toBeInTheDocument();
    expect(callsTo('POST', '/agents/7/block')[0]?.body).toEqual({ reason: 'Ishdan ketdi' });

    await user.click(screen.getByRole('button', { name: /^Jasur/ }));
    expect(screen.getByRole('dialog')).toHaveTextContent('Ishdan ketdi');
    await user.click(screen.getByRole('button', { name: "Joylarini ko'chirish" }));
    const move = screen.getByRole('dialog', { name: "Joylarini ko'chirish: Jasur Namunayev" });
    await user.selectOptions(within(move).getByLabelText('Qaysi agentga'), '7');
    await user.click(within(move).getByRole('button', { name: "O'tkazish" }));
    await waitFor(() => expect(screen.queryByRole('dialog')).not.toBeInTheDocument());
    const moved = callsTo('POST', '/agents/9/move-places')[0]!;
    expect(moved.body).toEqual({ to_agent_id: 7, all: true });
    expect(moved.headers.get('Idempotency-Key')).toMatch(/^[0-9a-f-]{36}$/);

    await user.click(screen.getByRole('button', { name: /^Jasur/ }));
    await user.click(screen.getByRole('button', { name: 'Blokdan chiqarish' }));
    await user.type(screen.getByLabelText('Sabab'), 'Ishga qaytdi');
    await user.click(screen.getByRole('button', { name: 'Blokdan chiqarish' }));
    expect(await screen.findByRole('dialog', { name: 'Taklif havolasi' })).toBeInTheDocument();
  });

  it('opens a place by its address, and "back" returns to the list', async () => {
    window.history.replaceState(null, '', '/agents?tab=places');
    const { user, callsTo } = setup();
    await user.click(await screen.findByRole('button', { name: /^Namuna oshxonasi 2/ }));
    // Nothing of a person is read before the place is chosen
    expect(callsTo('GET', `/agent-places/${UUID}`)).toHaveLength(0);
    const facts = await screen.findByRole('list', { name: 'Tekshiruv' });
    expect(window.location.search).toBe(`?tab=places&place=${WARNED}`);
    for (const warning of ['Restoran egasining roziligini tekshiring', "Agent joyda bo'lganini aniqlang", "O'xshash joy bor", 'Bu raqam RIZQIM agentiniki']) expect(facts).toHaveTextContent(warning);
    expect(facts).toHaveTextContent("Restoran: Namuna oshxonasi Namuna ko'chasi, 21, 40 metr narida, mos keladi: nomi, joylashuvi");
    expect(facts).toHaveTextContent("so'ralgan nom: Baraka oshxonasi");
    expect(facts).toHaveTextContent('Bu raqam RIZQIM agentiniki, restoran egasiniki emas.');
    expect(facts).toHaveTextContent("Arizani boshqa odam yozgan, unga ham qo'ng'iroq qiling: Salim aka");
    expect(facts).toHaveTextContent("3 ta taom, hammasida narx bor");
    expect(facts).toHaveTextContent("Xodimning ismi va raqamini o'qib bering: Dilnoza, +998 93 *** ** 22. U shu yerda ishlaydimi?");
    expect(screen.getByTestId('map')).toHaveTextContent('41.2756,69.2034');
    act(() => window.history.back());
    expect(await screen.findByText('Joyni tanlang')).toBeInTheDocument();
  });

  it('approves after the call with the TIN and the legal name of the version that was looked at', async () => {
    window.history.replaceState(null, '', `/agents?tab=places&place=${UUID}`);
    const answers = ['agent_place_approved.422.tin_invalid', 'agent_place_approved.409.duplicate', 'agent_place_approved.409.owner_phone_employee', 'agent_place_approved'];
    const place = dataOf<PlaceReview>('agent_place');
    const { user, callsTo } = setup({ [`GET /agent-places/${UUID}`]: withData('agent_place', { ...place, tin: null }), [`POST /agent-places/${UUID}/approve`]: () => say(answers.shift()!)() });
    const approve = await screen.findByRole('button', { name: "Qo'ng'iroq qildim, tasdiqlash" });
    expect(approve).toBeDisabled();
    expect(approve).toHaveAccessibleDescription('Tasdiqlash uchun STIR va yuridik nomini yozing.');
    await user.type(screen.getByLabelText('STIR'), '123 456 789');
    await user.type(screen.getByLabelText('Yuridik nomi'), '"NAMUNA TAOM" MCHJ');
    expect(screen.queryByText(/^Tasdiqlash uchun/)).not.toBeInTheDocument();
    await user.click(approve);
    expect(await screen.findByText("STIR 9 ta raqamdan iborat bo'lishi kerak.")).toBeInTheDocument();
    expect(screen.getByLabelText('STIR')).toHaveAttribute('aria-invalid', 'true');
    await user.click(approve);
    expect(await screen.findByText('Bu restoran allaqachon ulangan.')).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Namuna oshxonasi' })).toHaveAttribute('href', '/stores/21');
    await user.click(approve);
    await user.click(await screen.findByRole('checkbox', { name: /shu odamning o'zi/ }));
    await user.click(approve);
    expect(await screen.findByText('Joy tasdiqlandi. Agent endi uni ochishi mumkin.')).toBeInTheDocument();

    const calls = callsTo('POST', `/agent-places/${UUID}/approve`);
    const body = { version: place.version, called: true, tin: '123456789', legal_name: '"NAMUNA TAOM" MCHJ' };
    expect(calls.map((call) => call.body)).toEqual([body, body, body, { ...body, owner_is_employee: true }]);
    // A refusal is stored under its key: the next press is a request of its own
    expect(new Set(calls.map((call) => call.headers.get('Idempotency-Key'))).size).toBe(4);
    expect(window.location.search).toBe('?tab=places');
  });

  it('keeps the key while the answer is unknown', async () => {
    window.history.replaceState(null, '', `/agents?tab=places&place=${UUID}`);
    let times = 0;
    const { user, callsTo } = setup({ [`POST /agent-places/${UUID}/approve`]: () => (++times === 1 ? json({ success: false, message: 'Xato' }, 502) : say('agent_place_approved')()) });
    await user.type(await screen.findByLabelText('Yuridik nomi'), 'Namuna MCHJ');
    const tin = screen.getByLabelText<HTMLInputElement>('STIR');
    if (tin.value === '') await user.type(tin, '123456789');
    await user.click(screen.getByRole('button', { name: "Qo'ng'iroq qildim, tasdiqlash" }));
    await screen.findByRole('alert');
    await user.click(screen.getByRole('button', { name: "Qo'ng'iroq qildim, tasdiqlash" }));
    await screen.findByText('Joy tasdiqlandi. Agent endi uni ochishi mumkin.');
    const keys = callsTo('POST', `/agent-places/${UUID}/approve`).map((call) => call.headers.get('Idempotency-Key'));
    expect(keys[0]).toBe(keys[1]);
  });

  it('keeps what was typed and the reason when the place has changed meanwhile, and approves the new version', async () => {
    window.history.replaceState(null, '', `/agents?tab=places&place=${UUID}`);
    const place = dataOf<PlaceReview>('agent_place');
    let version = place.version;
    const { user, callsTo } = setup({
      [`GET /agent-places/${UUID}`]: () => withData('agent_place', { ...place, tin: '123456789', version, name: `Kafe ${version}` })(),
      [`POST /agent-places/${UUID}/approve`]: () => (version++ === place.version ? say('agent_place_approved.409.version_changed') : say('agent_place_approved'))(),
    });
    await user.type(await screen.findByLabelText('Yuridik nomi'), 'Namuna MCHJ');
    await user.click(screen.getByRole('button', { name: "Qo'ng'iroq qildim, tasdiqlash" }));
    expect(await screen.findByRole('heading', { name: `Kafe ${place.version + 1}` })).toBeInTheDocument();
    expect(screen.getByText(fixture('agent_place_approved.409.version_changed').response.message)).toBeInTheDocument();
    expect(screen.getByLabelText('Yuridik nomi')).toHaveValue('Namuna MCHJ');
    await user.click(screen.getByRole('button', { name: "Qo'ng'iroq qildim, tasdiqlash" }));
    await screen.findByText('Joy tasdiqlandi. Agent endi uni ochishi mumkin.');
    expect(callsTo('POST', `/agent-places/${UUID}/approve`).map((call) => (call.body as { version: number }).version)).toEqual([place.version, place.version + 1]);
  });

  it('reads the place again when somebody else was first', async () => {
    window.history.replaceState(null, '', `/agents?tab=places&place=${UUID}`);
    let changed = false;
    const place = dataOf<PlaceReview>('agent_place');
    const { user } = setup({
      [`GET /agent-places/${UUID}`]: () => json({ success: true, message: '', data: changed ? { ...place, step: 'returned', step_label: 'Qaytarildi', return_reason: 'Rasm xira' } : place }),
      [`POST /agent-places/${UUID}/return`]: () => {
        changed = true;
        return say('agent_place_approved.409.not_in_review')();
      },
    });
    await user.click(await screen.findByRole('button', { name: 'Agentga qaytarish' }));
    const dialog = screen.getByRole('dialog', { name: 'Agentga qaytarish: Namuna kafesi' });
    await user.type(within(dialog).getByLabelText('Sabab'), 'Menyuda narx xato');
    await user.click(within(dialog).getByRole('button', { name: 'Agentga qaytarish' }));
    expect(await within(dialog).findByText(fixture('agent_place_approved.409.not_in_review').response.message)).toBeInTheDocument();
    expect(await screen.findByText('Agentga qaytarilgan: Rasm xira')).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: /tasdiqlash/ })).not.toBeInTheDocument();
  });

  it('returns a place with a reason', async () => {
    window.history.replaceState(null, '', `/agents?tab=places&place=${UUID}`);
    const { user, callsTo } = setup({ [`POST /agent-places/${UUID}/return`]: say('agent_place_returned') });
    await user.click(await screen.findByRole('button', { name: 'Agentga qaytarish' }));
    const dialog = screen.getByRole('dialog');
    await user.type(within(dialog).getByLabelText('Sabab'), 'Menyuda narx xato');
    await user.click(within(dialog).getByRole('button', { name: 'Agentga qaytarish' }));
    expect(await screen.findByText(fixture('agent_place_returned').response.message)).toBeInTheDocument();
    expect(callsTo('POST', `/agent-places/${UUID}/return`)[0]?.body).toEqual({ reason: 'Menyuda narx xato' });
  });

  it('gives one place of a blocked agent to another', async () => {
    window.history.replaceState(null, '', '/agents?tab=places');
    const row = dataOf<PlaceQueuePage>('agent_places.unassigned').places[0]!;
    const { user, callsTo } = setup({
      'GET /agent-places': () => say(window.location.search.includes('unassigned') ? 'agent_places.unassigned' : 'agent_places.check')(),
      [`GET /agent-places/${row.uuid}`]: withData('agent_place', { ...dataOf<PlaceReview>('agent_place'), uuid: row.uuid, name: row.name, agent: row.agent, step: row.step, step_label: row.step_label, photo: false, stand_photo: false }),
      'POST /agents/9/move-places': say('agents_moved'),
    });
    await user.click(await screen.findByRole('button', { name: 'Agentsiz qolgan (1)' }));
    await user.click(await screen.findByRole('button', { name: /^Namuna fast food/ }));
    await user.click(await screen.findByRole('button', { name: 'Boshqa agentga berish' }));
    const select = await screen.findByLabelText('Qaysi agentga');
    await within(select).findByRole('option', { name: /^Sardor/ });
    await user.selectOptions(select, String(dataOf<AgentList>('agents').agents[0]!.id));
    await user.click(screen.getByRole('button', { name: "O'tkazish" }));
    expect(await screen.findByText(fixture('agents_moved').response.message)).toBeInTheDocument();
    expect(callsTo('POST', '/agents/9/move-places')[0]?.body).toEqual({ to_agent_id: 7, place_uuids: [row.uuid] });
    expect(window.location.search).toBe('?tab=places&queue=unassigned');
  });
});
