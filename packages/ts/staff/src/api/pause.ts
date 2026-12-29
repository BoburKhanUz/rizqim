import type { StaffApi } from './client';
import { isStaffApiError, unwrap } from './errors';
import type { ManagedBranch } from './management';
import type { OkData } from './types';

// Phase 8 (H2-W): a branch's pause ("Band"): closed to new marketplace orders until a moment, then open by itself. The hall, the
// till and the orders already placed go on (docs/PHASE8_PLAN.md 6.2 and 6.8, fixtures `pause.*` and `branches.list`).
//
// `pause` of GET /owner/branches: no key: the store does not use the partner app, there is nothing to show; null: not paused.

export const PAUSE_MINUTES = [15, 30, 60, 120] as const;
export type PauseLength = (typeof PAUSE_MINUTES)[number] | 'until_close';

// What a branch is after its pause was started or ended, by the server's clock (`server_time`)
export type BranchPauseAnswer = OkData<'branchPause.pause'>;

// What the pause's screens read of a branch (GET /owner/branches)
export type PausableBranch = Pick<ManagedBranch, 'id' | 'name' | 'status' | 'is_active' | 'is_open_now' | 'working_hours' | 'pause'>;

export const hasPauses = (branches: readonly Pick<PausableBranch, 'pause'>[] | undefined): boolean => branches?.some((branch) => branch.pause !== undefined) === true;
export const isPaused = (branch: Pick<PausableBranch, 'pause'>): boolean => branch.pause != null;
// A branch closed by hand is not paused: the pause would open it at its end (409 `branch_not_open`)
export const canPause = (branch: PausableBranch): boolean => isPaused(branch) || (branch.pause === null && branch.status === 'active' && branch.is_active);

// Paused already: the new end replaces the old one. No Idempotency-Key: the same request again counts from the second one.
export async function startBranchPause(api: StaffApi, branchId: number, length: PauseLength): Promise<BranchPauseAnswer> {
  const body = length === 'until_close' ? { until_close: true } : { minutes: length };
  return unwrap(await api.client.POST('/v1/owner/branches/{id}/pause', { params: { path: { id: String(branchId) } }, body })).data;
}

// Not paused (any more): 200, nothing changes, and `status` says how the branch is
export async function endBranchPause(api: StaffApi, branchId: number): Promise<BranchPauseAnswer> {
  return unwrap(await api.client.DELETE('/v1/owner/branches/{id}/pause', { params: { path: { id: String(branchId) } } })).data;
}

// The list of the branches does not say what time it is at the server; the list of the alerts does
export async function fetchServerTime(api: StaffApi): Promise<string> {
  return unwrap(await api.client.GET('/v1/staff/alerts', { params: { query: {} } })).data.server_time;
}

// No answer, or one that does not say whether the change was made. A route that is not built (501) has made none.
export const isAnswerLost = (error: unknown): boolean => !isStaffApiError(error) || (error.status >= 500 && error.status !== 501);
