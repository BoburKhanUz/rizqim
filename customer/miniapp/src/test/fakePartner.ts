// The partner app's server of the staff screens' tests: the shared fake of @rizqim/staff, held there against the frozen fixtures
import { FakePartner } from '../../../../packages/ts/staff/src/test/fakePartner';
import { partnerFixture } from '../../../../packages/ts/staff/src/test/partnerFixtures';
import { reply, type FakeCall } from './staffFetch';

export const makeFakePartner = (): FakePartner => new FakePartner(partnerFixture);

// The answer to an alert call of stubStaffApi; undefined for any other call
export function answerPartner(partner: FakePartner, call: FakeCall, permissions: readonly string[] = ['orders.view', 'orders.manage']) {
  const answer = partner.handle({ method: call.method, path: `/v1${call.path}`, query: call.query }, { id: 2, name: 'Bobur Menejer', role: 'manager', permissions, branchId: null }, 'miniapp');
  return answer ? reply(answer.status, answer.body) : undefined;
}
