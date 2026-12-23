import { afterEach, beforeEach } from 'vitest';
import { setSession } from '@/lib/session/client';
import { json } from '@/test/helpers';
import { permissionsAnswer } from '../../menu/menuFixtures';

export const ok = (data: unknown, meta?: object) => json({ success: true, data, ...(meta ? { meta } : {}) });

export function signIn() {
  beforeEach(() => setSession({ accessToken: 'token', expiresAt: Date.now() + 600_000, user: { id: 7, name: 'Aziz', role: 'owner' } }));
  afterEach(() => setSession(null));
}

export const balance = (id: number, name: string, over: object = {}) => ({
  ingredient_id: id, name, base_unit: 'kg', archived: false, negative: false, moved: true, quantity: '12.500000', last_in_at: '2026-12-20T06:00:00Z', last_movement_at: '2026-12-22T06:00:00Z', avg_cost: '95000.0000', value: '1187500.00', ...over,
});

export const stockRoutes = (permissions: string[] = ['stock.view', 'costs.view']) => ({
  'GET /api/v1/me/permissions': () => permissionsAnswer(permissions),
  'GET /api/v1/owner/branches': () => ok([{ id: 1, name: 'Chilonzor' }, { id: 2, name: 'Yunusobod' }]),
  'GET /api/v1/owner/stock/balances': () =>
    ok({ sees_money: permissions.includes('costs.view'), balances: [balance(1, "Go'sht"), balance(2, 'Guruch', { quantity: '-3.250000', avg_cost: null, value: null }), balance(3, 'Tuz', { quantity: '0.000000', last_in_at: null, last_movement_at: null, moved: false })] }, { low_count: 0 }),
});
