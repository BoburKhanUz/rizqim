import { isStaffApiError } from './errors';

// Phase 7 (K1): a store that asks its couriers for the customer's code answers POST /orders/{uuid}/complete with a 422:
//   confirmation_required  no code was sent
//   code_invalid           not this code; `attempts_left` more tries
//   code_locked            five wrong codes: only the store can confirm the delivery now
// The order stays on the way each time. The staff's own route (POST /staff/orders/{uuid}/status) takes no code: to the order's
// own courier it answers a 409 `confirmation_required`, which asks for the code just the same.

export const DELIVERY_CODE_LENGTH = 4;

export type DeliveryCodeProblem = { kind: 'required' } | { kind: 'invalid'; attemptsLeft: number | null } | { kind: 'locked' };

export function deliveryCodeProblem(error: unknown): DeliveryCodeProblem | null {
  if (!isStaffApiError(error) || (error.status !== 422 && error.status !== 409)) return null;
  if (error.reason === 'confirmation_required') return { kind: 'required' };
  if (error.status !== 422) return null;
  if (error.reason === 'code_locked') return { kind: 'locked' };
  if (error.reason !== 'code_invalid') return null;
  const left = (error.body as { data?: { attempts_left?: unknown } }).data?.attempts_left;
  return { kind: 'invalid', attemptsLeft: typeof left === 'number' ? left : null };
}
