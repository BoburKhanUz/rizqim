import { afterEach, beforeEach } from 'vitest';
import { setSession } from '@/lib/session/client';
import { json } from '@/test/helpers';
import { permissionsAnswer } from '../../menu/menuFixtures';

export const ok = (data: unknown) => json({ success: true, data });

export function signIn() {
  beforeEach(() => setSession({ accessToken: 'token', expiresAt: Date.now() + 600_000, user: { id: 7, name: 'Aziz', role: 'owner' } }));
  afterEach(() => setSession(null));
}

export const count = (over: object = {}) => ({
  uuid: 'c1', branch_id: 1, status: 'draft', status_label: 'Qoralama', branch_name: 'Chilonzor', note: null, lines_count: 1, created_at: '2026-12-22T06:00:00Z', created_by: { id: 7, name: 'Aziz' },
  submitted_at: null, submitted_by: null, counted_at: null, posted_at: null, posted_by: null, cancelled_at: null, cancelled_by: null, cancel_reason: null, reopen_reason: null, ...over,
});

export const detail = (over: object = {}, lines: object[] = [{ ingredient_id: 1, quantity: '12.500000' }]) => ({
  count: count(over),
  lines,
  ingredients: [
    { id: 1, name: 'Guruch', base_unit: 'kg' },
    { id: 2, name: 'Tuz', base_unit: 'kg' },
  ],
});

export const baseRoutes = (permissions: string[], role = 'owner') => ({
  'GET /api/v1/me/permissions': () => permissionsAnswer(permissions, { role }),
  'GET /api/v1/owner/branches': () => ok([{ id: 1, name: 'Chilonzor' }]),
});
