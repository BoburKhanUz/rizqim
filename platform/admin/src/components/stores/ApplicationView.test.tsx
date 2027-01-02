import { readFileSync } from 'node:fs';
import { join } from 'node:path';
import { cleanup, fireEvent, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it } from 'vitest';
import { json, meBody, mockFetch, ok, refusal, renderPage } from '@/test/helpers';
import { ApplicationView } from './ApplicationView';
import { applicationCard } from './fixtures';

const PERMS = ['stores.view', 'stores.manage'].map((name) => `admin.${name}`);
const UUID = '7a7a7a7a-0000-4000-8000-000000000007';

function setup(routes: Parameters<typeof mockFetch>[0] = {}) {
  const mocks = mockFetch({
    'GET /auth/me': () => json(meBody({ permissions: PERMS })),
    [`GET /store-applications/${UUID}`]: () => ok(applicationCard()),
    ...routes,
  });
  renderPage(<ApplicationView uuid={UUID} />);
  return { ...mocks, user: userEvent.setup() };
}

describe('ApplicationView', () => {
  it('ticks a checklist item and moves to the next stage, showing the refusal in words', async () => {
    const ticked = applicationCard({ checklist: applicationCard().checklist.map((stage) => (stage.stage === 'application' ? { ...stage, items: stage.items.map((item) => ({ ...item, done: true, ticked: true })) } : stage)) });
    let move = 0;
    const { user, callsTo } = setup({
      [`POST /store-applications/${UUID}/checklist`]: () => ok(ticked),
      [`POST /store-applications/${UUID}/stage`]: () =>
        ++move === 1
          ? refusal(422, "«Ariza» bosqichining ro'yxati tugallanmagan: Restoran egasi bilan bog'lanildi.", { reason: 'checklist_incomplete', stage: 'application', missing: ['contacted'] })
          : ok(applicationCard({ stage: 'review', stage_label: 'Tekshiruv' })),
    });

    await user.click(await screen.findByRole('button', { name: 'Keyingi bosqich: Tekshiruv' }));
    expect(await screen.findByText("«Ariza» bosqichining ro'yxati tugallanmagan: Restoran egasi bilan bog'lanildi.")).toBeInTheDocument();

    await user.click(within(screen.getByRole('list', { name: 'Ariza' })).getByRole('checkbox', { name: /Restoran egasi bilan bog'lanildi/ }));
    expect(callsTo('POST', `/store-applications/${UUID}/checklist`)[0]?.body).toEqual({ item: 'contacted', done: true });
    await user.click(screen.getByRole('button', { name: 'Keyingi bosqich: Tekshiruv' }));
    expect(await screen.findByText("Ariza «Tekshiruv» bosqichiga o'tdi.")).toBeInTheDocument();
  });

  it('converts to a store with its hours, asks about an owner who works elsewhere, and shows the owner link once', async () => {
    let attempt = 0;
    const { user, callsTo } = setup({
      'GET /stores/lookup': () => ok({ stores: [], regions: [{ id: 1, name: 'Toshkent shahri' }], districts: [{ id: 3, name: 'Chilonzor tumani' }] }),
      [`POST /store-applications/${UUID}/convert`]: () => ++attempt === 1 ? refusal(409, 'Bu raqam boshqa restoran xodimining hisobida bor.', { reason: 'owner_phone_employee' }) : ok({ application: applicationCard({ store: { id: 40, name: "Choyxona Navro'z", status: 'pending' }, actions: { manage: true, convert: false, reject: true } }), store_id: 40, invite_link: 'https://t.me/rizqim_bot?start=invite_xyz' }),
    });
    await user.click(await screen.findByRole('button', { name: 'Restoranni yaratish' }));
    const dialog = screen.getByRole('dialog', { name: 'Arizadan restoran yaratish' });
    await user.selectOptions(await within(dialog).findByLabelText('Tuman'), 'Chilonzor tumani');
    await user.type(within(dialog).getByLabelText('Filial manzili'), 'Chilonzor 9');
    await user.type(within(dialog).getByLabelText('Kenglik (lat)'), '41.28');
    await user.type(within(dialog).getByLabelText('Uzunlik (lng)'), '69.2');
    await user.type(within(dialog).getByLabelText('Sabab'), 'Hujjatlar tekshirildi');
    expect(within(dialog).getByRole('button', { name: 'Restoranni yaratish' })).toBeDisabled();
    fireEvent.change(within(dialog).getByLabelText('Ochilish vaqti'), { target: { value: '10:00' } });
    fireEvent.change(within(dialog).getByLabelText('Yopilish vaqti'), { target: { value: '22:00' } });
    await user.click(within(dialog).getByRole('button', { name: 'Restoranni yaratish' }));
    expect(await within(dialog).findByText('Bu raqam boshqa restoran xodimining hisobida bor.')).toBeInTheDocument();
    await user.click(within(dialog).getByRole('checkbox', { name: /shu odamning o'zi/ }));
    // Told before the store is made, and again next to the link
    const linkWaits = /Telegram havola u boshqa restoranda xodim ekan ochilmaydi.*SMS kod bilan kirsin/;
    expect(within(dialog).getByText(linkWaits)).toBeInTheDocument();
    await user.click(within(dialog).getByRole('button', { name: 'Restoranni yaratish' }));

    const link = await screen.findByRole('dialog', { name: 'Havola tayyor' });
    expect(within(link).getByDisplayValue('https://t.me/rizqim_bot?start=invite_xyz')).toBeInTheDocument();
    expect(within(link).getByRole('link', { name: 'Restoran kartasi' })).toHaveAttribute('href', '/stores/40');
    expect(within(link).getByText(linkWaits)).toBeInTheDocument();
    expect(callsTo('POST', `/store-applications/${UUID}/convert`)[0]?.body).not.toHaveProperty('owner_is_employee');
    expect(callsTo('POST', `/store-applications/${UUID}/convert`)[1]?.body).toEqual({
      branch_region_id: 1,
      branch_district_id: 3,
      branch_address: 'Chilonzor 9',
      branch_lat: '41.28',
      branch_lng: '69.2',
      branch_radius: '5',
      branch_open_time: '10:00',
      branch_close_time: '22:00',
      owner_is_employee: true,
      reason: 'Hujjatlar tekshirildi',
    });
  });

  it('says nothing about another store when the owner works in none', async () => {
    const { user } = setup({
      'GET /stores/lookup': () => ok({ stores: [], regions: [{ id: 1, name: 'Toshkent shahri' }], districts: [{ id: 3, name: 'Chilonzor tumani' }] }),
      [`POST /store-applications/${UUID}/convert`]: () => ok({ application: applicationCard(), store_id: 40, invite_link: 'https://t.me/rizqim_bot?start=invite_xyz' }),
    });
    await user.click(await screen.findByRole('button', { name: 'Restoranni yaratish' }));
    const dialog = screen.getByRole('dialog', { name: 'Arizadan restoran yaratish' });
    await user.selectOptions(await within(dialog).findByLabelText('Tuman'), 'Chilonzor tumani');
    for (const [label, value] of [['Filial manzili', 'Chilonzor 9'], ['Kenglik (lat)', '41.28'], ['Uzunlik (lng)', '69.2'], ['Sabab', 'Hujjatlar tekshirildi'], ['Ochilish vaqti', '10:00'], ['Yopilish vaqti', '22:00']] as const) {
      fireEvent.change(within(dialog).getByLabelText(label), { target: { value } });
    }
    await user.click(within(dialog).getByRole('button', { name: 'Restoranni yaratish' }));
    const link = await screen.findByRole('dialog', { name: 'Havola tayyor' });
    expect(within(link).queryByText(/xodim ekan ochilmaydi/)).toBeNull();
    expect(screen.getByText('Restoran yaratildi. Telegram havolani restoran egasiga yuboring.')).toBeInTheDocument();
  });

  it('rejects with a reason', async () => {
    const rejected = applicationCard({ stage: 'rejected', stage_label: 'Rad etildi', rejected_reason: 'Hujjat yoq', actions: { manage: true, convert: false, reject: false } });
    let current = applicationCard();
    const { user } = setup({
      [`GET /store-applications/${UUID}`]: () => ok(current),
      [`POST /store-applications/${UUID}/reject`]: () => {
        current = rejected;
        return ok(rejected);
      },
    });
    await user.click(await screen.findByRole('button', { name: 'Rad etish' }));
    const dialog = screen.getByRole('dialog', { name: 'Arizani rad etish' });
    await user.type(within(dialog).getByLabelText('Sabab'), 'Hujjat yoq');
    await user.click(within(dialog).getByRole('button', { name: 'Rad etish' }));
    expect(await screen.findByText('Ariza rad etildi.')).toBeInTheDocument();
    expect(screen.getByText('Rad etildi: Hujjat yoq')).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Qayta ochish' })).toBeInTheDocument();
  });

  const agents = JSON.parse(readFileSync(join(process.cwd(), '../../packages/api-spec/fixtures/agents/admin.agents.json'), 'utf8')).response;
  const GIVE = `POST /store-applications/${UUID}/agent`;

  it('gives an application from the site to an agent who works, and then says whose it is', async () => {
    const agent = { id: 7, name: 'Sardor Namunayev', place_uuid: '0198c0de-0000-4000-8000-000000000002', step: 'lead', step_label: 'Saytdan ariza' };
    let given = false;
    const { user, callsTo } = setup({
      'GET /auth/me': () => json(meBody({ permissions: [...PERMS, 'admin.agents.view', 'admin.agents.manage'], agents: true })),
      [`GET /store-applications/${UUID}`]: () => ok(applicationCard({ agent: given ? agent : null })),
      'GET /agents': () => json(agents),
      [GIVE]: () => {
        given = true;
        return ok(agent);
      },
    });
    expect(await screen.findByText('Berilmagan')).toBeInTheDocument();
    await user.click(screen.getByRole('button', { name: 'Agentga berish' }));
    const dialog = screen.getByRole('dialog', { name: 'Agentga berish' });
    await within(dialog).findByRole('option', { name: 'Sardor Namunayev, Chilonzor tumani' });
    // The invited and the blocked one cannot take work
    expect(within(dialog).getAllByRole('option')).toHaveLength(2);
    await user.selectOptions(within(dialog).getByLabelText('Agent'), '7');
    await user.click(within(dialog).getByRole('button', { name: 'Agentga berish' }));
    expect(await screen.findByRole('link', { name: 'Sardor Namunayev' })).toHaveAttribute('href', '/agents?tab=places&place=0198c0de-0000-4000-8000-000000000002');
    expect(screen.getByText('Ariza agentga berildi.')).toBeInTheDocument();
    expect(callsTo('POST', `/store-applications/${UUID}/agent`)[0]?.body).toEqual({ agent_id: 7 });
  });

  it('has no row of the agent while agents are off, and no button for who may not give it', async () => {
    setup();
    await screen.findByText("Mas'ul yo'q");
    expect(screen.queryByText('Agent')).not.toBeInTheDocument();
    cleanup();
    setup({ [`GET /store-applications/${UUID}`]: () => ok(applicationCard({ agent: null })) });
    expect(await screen.findByText('Berilmagan')).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Agentga berish' })).not.toBeInTheDocument();
  });
});
