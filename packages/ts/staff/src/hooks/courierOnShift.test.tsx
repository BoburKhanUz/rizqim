import { renderHook, waitFor } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { json, makeQueryClient, mockFetch, ok, wrapperFor } from '../test/helpers';
import { useCourierOnShift } from './courierOnShift';

const LIVE = 'GET /api/v1/dispatch/couriers/live';
const LIST = 'GET /api/v1/couriers';
const ASSIGN = ['orders.manage', 'orders.assign_courier'];
const live = (on_shift: boolean) => ({ courier: { id: 7, name: 'Bobur' }, on_shift, online: on_shift, needs_reassign: false, active_deliveries: 0, last_seen_s: null, position: null });
const person = (name: string, role: string) => ({ id: 7, name, role, phone: null, telegram_username: null, branch_id: null, courier_type: 'own' });
const OFF = () => json({ success: false, message: 'Kuryer ilovasi yoqilmagan.', data: { reason: 'courier_app_off' } }, 403);

afterEach(() => vi.unstubAllGlobals());

const setup = (permissions: readonly string[] | null, enabled = true) => renderHook(() => useCourierOnShift(permissions, { enabled }), { wrapper: wrapperFor(makeQueryClient()) });

describe('useCourierOnShift', () => {
  it('follows the shifts in a store with the courier app', async () => {
    mockFetch({ [LIVE]: () => ok([live(true)]) });
    const { result } = setup(ASSIGN);
    expect(result.current).toBe(false); // not known yet
    await waitFor(() => expect(result.current).toBe(true));
    const { calls } = mockFetch({ [LIVE]: () => ok([live(false)]) });
    const nobody = setup(ASSIGN);
    await waitFor(() => expect(calls.length).toBeGreaterThan(1));
    expect(nobody.result.current).toBe(false);
  });

  it('counts the couriers of a store without the app, never its manager or owner', async () => {
    mockFetch({ [LIVE]: OFF, [LIST]: () => ok([person('Ali (Biznes egasi / Owner)', 'owner'), person('Bobur (Kuryer)', 'courier')]) });
    const couriers = setup(ASSIGN);
    await waitFor(() => expect(couriers.result.current).toBe(true));
    const { calls } = mockFetch({ [LIVE]: OFF, [LIST]: () => ok([person('Ali (Biznes egasi / Owner)', 'owner'), person('Vali (Kuryer)', 'manager')]) });
    const alone = setup(ASSIGN);
    await waitFor(() => expect(calls).toHaveLength(2));
    expect(alone.result.current).toBe(false);
  });

  it('asks nothing where no order needs it, nor for somebody who assigns nobody', () => {
    const { calls } = mockFetch({});
    expect(setup(ASSIGN, false).result.current).toBe(false);
    expect(setup(['orders.manage']).result.current).toBe(false);
    expect(calls).toHaveLength(0);
  });
});
