// The courier server of the staff screens' tests: the shared fake of @rizqim/staff, held there against the frozen fixtures
import { courierFixture } from '../../../../packages/ts/staff/src/test/courierFixtures';
import { FakeDispatch } from '../../../../packages/ts/staff/src/test/fakeDispatch';
import { reply, type FakeCall } from './staffFetch';

export { courierFixture };

export const makeFakeDispatch = (): FakeDispatch => new FakeDispatch(courierFixture);

// The answer to a /dispatch call of stubStaffApi; undefined for any other call
export function answerDispatch(dispatch: FakeDispatch, call: FakeCall, permissions: readonly string[]) {
  const answer = dispatch.handle(
    { method: call.method, path: `/v1${call.path}`, query: call.query, body: (call.body as Record<string, unknown> | undefined) ?? null, idempotencyKey: call.idempotencyKey ?? null },
    { id: 2, name: 'Bobur Menejer', permissions, branchId: 1 },
  );
  return answer ? reply(answer.status, answer.body) : undefined;
}
