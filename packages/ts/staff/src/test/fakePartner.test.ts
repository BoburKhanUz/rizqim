import { describe, expect, it } from 'vitest';
import type { DispatchReply } from './fakeDispatch';
import { FakePartner, type PartnerPerson } from './fakePartner';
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
});
