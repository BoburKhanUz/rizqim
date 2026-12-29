import { describe, expect, it } from 'vitest';
import type { DispatchReply } from './fakeDispatch';
import { FakePartner, type FakePausable, type PartnerPerson } from './fakePartner';
import { partnerFixture } from './partnerFixtures';

// The browser tests are only as good as the server they talk to: the fake is held against the frozen answers of the contract.

const ALI: PartnerPerson = { id: 41, name: 'Ali Valiyev', role: 'owner', permissions: ['orders.view', 'orders.manage'], branchId: null };

const start = () => {
  const fake = new FakePartner(partnerFixture);
  fake.on = true;
  return fake;
};
const ask = (fake: FakePartner, name: string, person = ALI, path?: string) => {
  const { request } = partnerFixture(name);
  return fake.handle({ method: request.method, path: path ?? request.path.replace('/api', ''), query: {} }, person);
};
const shape = (value: unknown): unknown => {
  if (Array.isArray(value)) return value.length ? [shape(value[0])] : [];
  if (value !== null && typeof value === 'object') return Object.fromEntries(Object.keys(value).sort().map((key) => [key, shape((value as Record<string, unknown>)[key])]));
  return value === null ? 'null' : typeof value;
};
const same = (reply: DispatchReply | null, name: string) => {
  const fixture = partnerFixture(name);
  expect(reply?.status, name).toBe(fixture.status);
  expect(shape(reply?.body), name).toEqual(shape(fixture.response));
};

describe('the partner app server of the browser tests', () => {
  it('answers the list, the bootstrap and "Ko\'rdim" in their frozen shape', () => {
    const fake = start();
    same(ask(fake, 'alerts.list.empty'), 'alerts.list.empty');
    fake.addAlert({ id: 5013, branch_id: 12 });
    same(ask(fake, 'alerts.list'), 'alerts.list');
    fake.branches = partnerFixture('app.bootstrap.not_ready').response.data.branches as FakePartner['branches'];
    same(ask(fake, 'app.bootstrap', { ...ALI, role: 'manager', branchId: 12 }), 'app.bootstrap');
    same(ask(fake, 'alerts.ack'), 'alerts.ack');
    same(ask(fake, 'alerts.list.empty'), 'alerts.list.empty');
  });

  it('keeps the first answer whoever repeats it', () => {
    const fake = start();
    fake.addAlert({ id: 5013 });
    const first = ask(fake, 'alerts.ack');
    expect(ask(fake, 'alerts.ack.repeated', { ...ALI, id: 42, name: 'Vali' })).toEqual(first);
    same(first, 'alerts.ack.repeated');
  });

  it('answers what became of an alert nobody answered', () => {
    const fake = start();
    const alert = fake.addAlert({ id: 5013, state: 'expired' });
    same(ask(fake, 'alerts.ack.late'), 'alerts.ack.late');
    expect(alert.state).toBe('expired');
    const other = start();
    other.addAlert({ id: 5013 });
    other.statusOf = () => 'canceled';
    same(ask(other, 'alerts.ack.void'), 'alerts.ack.void');
    const moved = start();
    moved.addAlert({ id: 5013 });
    moved.statusOf = () => 'preparing';
    same(ask(moved, 'alerts.ack.system'), 'alerts.ack.system');
  });

  it('refuses in the order of the server: the feature, the person, the record', () => {
    const fake = start();
    const cook = { ...ALI, role: 'kitchen', permissions: ['orders.view'] };
    same(ask(fake, 'alerts.list', cook), 'error.403.forbidden');
    same(ask(fake, 'app.bootstrap.403.role_not_supported', cook), 'app.bootstrap.403.role_not_supported');
    same(ask(fake, 'alerts.ack.404.not_found'), 'alerts.ack.404.not_found');
    fake.addAlert({ id: 5012, kind: 'accept' });
    same(ask(fake, 'alerts.ack.422.decision_required'), 'alerts.ack.422.decision_required');
    fake.addAlert({ id: 5014, branch_id: 13 });
    same(ask(fake, 'alerts.ack.404.not_found', { ...ALI, branchId: 12 }, '/v1/staff/alerts/5014/ack'), 'alerts.ack.404.not_found');
    fake.on = false;
    same(ask(fake, 'alerts.list', cook), 'error.403.partner_app_off');
    expect(fake.handle({ method: 'GET', path: '/v1/staff/orders', query: {} }, ALI)).toBeNull();
  });

  describe('a branch\'s pause', () => {
    const OWNER: PartnerPerson = { ...ALI, permissions: ['branches.manage'] };
    const branches = (over: Partial<FakePausable> = {}) => {
      const fake = start();
      fake.setTime('2027-01-15T08:00:00.000Z');
      fake.premises = (partnerFixture('branches.list').response.data as unknown as FakePausable[]).map((branch) => ({ ...branch, status: 'active', is_open_now: true, pause: undefined, ...over }));
      return { fake, branch: fake.premises[0]! };
    };
    const press = (fake: FakePartner, name: string, person = OWNER) => {
      const { request } = partnerFixture(name);
      return fake.handle({ method: request.method, path: request.path.replace('/api', ''), query: {}, body: request.body as Record<string, unknown> | null }, person);
    };
    const night = { open: '18:00', close: '03:00', all_day: false, overnight: true, timezone: 'Asia/Tashkent' };

    it('is started, replaced and ended in the frozen shape', () => {
      const { fake, branch } = branches();
      for (const name of ['pause.start', 'pause.start.replaced', 'pause.start.until_close', 'pause.end', 'pause.end.not_paused']) {
        if (name === 'pause.end.not_paused') fake.changeBranch(branch, { status: 'temporarily_closed' });
        const reply = press(fake, name);
        same(reply, name);
        const [now, frozen] = [reply!.body, partnerFixture(name).response].map((body) => (body as { data: { status: string; is_open_now: boolean; pause: { until: string } | null } }).data) as [never, never];
        const seen = ({ status, is_open_now, pause }: { status: string; is_open_now: boolean; pause: { until: string } | null }) => ({ status, is_open_now, until: pause?.until.slice(0, 16) });
        expect(seen(now), name).toEqual(seen(frozen));
      }
    });

    it('is refused as the contract says', () => {
      same(press(branches().fake, 'pause.start.404.not_found'), 'pause.start.404.not_found');
      same(press(branches().fake, 'pause.start', { ...OWNER, branchId: 13 }), 'pause.start.404.not_found');
      same(press(branches({ status: 'temporarily_closed' }).fake, 'pause.start.409.branch_not_open'), 'pause.start.409.branch_not_open');
      same(press(branches({ is_active: false }).fake, 'pause.start.409.branch_not_open'), 'pause.start.409.branch_not_open');
      same(press(branches({ working_hours: { ...night, open: null, close: null, all_day: true } }).fake, 'pause.start.422.no_closing_time'), 'pause.start.422.no_closing_time');
      same(press(branches({ working_hours: night }).fake, 'pause.start.422.outside_hours'), 'pause.start.422.outside_hours');
      same(press(branches().fake, 'pause.start', ALI), 'error.403.forbidden');
      const { fake } = branches();
      expect(fake.handle({ method: 'POST', path: '/v1/owner/branches/12/pause', query: {}, body: { minutes: 45 } }, OWNER)?.status).toBe(422);
      expect(fake.handle({ method: 'POST', path: '/v1/owner/branches/12/pause', query: {}, body: { minutes: 30, until_close: true } }, OWNER)?.status).toBe(422);
      fake.on = false;
      same(press(fake, 'pause.start', ALI), 'error.403.partner_app_off');
    });

    it('until the closing after midnight ends that very night', () => {
      const { fake, branch } = branches({ working_hours: night });
      fake.setTime('2027-01-15T15:00:00.000Z');
      press(fake, 'pause.start.until_close');
      expect(branch.pause).toEqual({ until: '2027-01-15T22:00:00.000Z' });
    });

    it('ends with any status sent, which stands, not with another field, and ends by itself', () => {
      const { fake, branch } = branches();
      press(fake, 'pause.start');
      fake.changeBranch(branch, { name: 'Markaz' });
      expect(fake.shownBranch(branch).pause).not.toBeNull();
      fake.changeBranch(branch, { status: 'temporarily_closed' });
      expect(fake.shownBranch(branch)).toMatchObject({ status: 'temporarily_closed', pause: null });
      branch.status = 'active';
      press(fake, 'pause.start');
      fake.changeBranch(branch, { status: 'inactive' });
      expect(fake.shownBranch(branch)).toMatchObject({ status: 'inactive', pause: null });
      branch.status = 'active';
      press(fake, 'pause.start');
      fake.endPauses();
      expect(branch.status).toBe('temporarily_closed');
      fake.setTime('2027-01-15T08:31:00.000Z');
      fake.endPauses();
      expect(fake.shownBranch(branch)).toMatchObject({ status: 'active', is_open_now: true, pause: null });
      fake.on = false;
      expect(fake.shownBranch(branch)).not.toHaveProperty('pause');
    });
  });
});
