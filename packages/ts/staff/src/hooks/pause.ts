import { useEffect, useMemo, useState } from 'react';
import { useMutation, useQuery, useQueryClient, type Query, type QueryClient } from '@tanstack/react-query';
import type { BranchListItem } from '../api/board';
import type { StaffApi } from '../api/client';
import { fetchMenuBranches, type MenuBranch } from '../api/menuAdmin';
import { endBranchPause, fetchServerTime, hasPauses, isAnswerLost, isPaused, startBranchPause, type BranchPauseAnswer, type PausableBranch, type PauseLength } from '../api/pause';
import { boardKeys, useBranchList } from './board';
import { useStaffApi } from './context';
import { AT_ONCE } from './dispatch';
import { menuAdminKeys } from './menuAdmin';
import { partnerKeys } from './partner';

// Phase 8 (H2-W): a branch's pause on the branch page and on the orders board. The state is always the server's: what it answered,
// or its list read again; nothing is worked out here. A store without the partner app (no `pause` in its list) is asked nothing.

export const serverClockKey = ['server-clock'] as const;

// A pause ends by itself, is ended by a colleague or on the phone: while one is on screen the list is read this often
export const PAUSE_READ_MS = 20_000;
const CLOCK_STALE_MS = 10 * 60_000;
const TICK_MS = 5_000;

// --- The lists of branches on this device ------------------------------------------------------------------------------

// GET /owner/branches is held twice: by the management screens and by the panel's branch picker, which the board reads
const LISTS = [menuAdminKeys.branches, boardKeys.branches] as const;

// What the server has just said, in both. A read under way may be from before it, so it is given up.
async function putInLists(queryClient: QueryClient, change: (branches: MenuBranch[]) => MenuBranch[]): Promise<void> {
  await Promise.all(LISTS.map((queryKey) => queryClient.cancelQueries({ queryKey })));
  for (const queryKey of LISTS) queryClient.setQueryData<MenuBranch[]>(queryKey, (branches) => branches && change(branches));
}

export const branchesHavePauses = (queryClient: QueryClient): boolean => LISTS.some((queryKey) => hasPauses(queryClient.getQueryData<MenuBranch[]>(queryKey)));

export function rereadBranchLists(queryClient: QueryClient): void {
  // Which branches lack a ready phone goes by the open ones
  for (const queryKey of [...LISTS, partnerKeys.branches]) void queryClient.invalidateQueries({ queryKey });
}

// A branch changed by hand (PATCH): a changed status has ended its pause, and no screen may show the old one meanwhile
export async function putChangedBranch(queryClient: QueryClient, saved: MenuBranch): Promise<void> {
  if (saved.pause === undefined) return;
  await putInLists(queryClient, (branches) => branches.map((branch) => (branch.id === saved.id ? saved : branch)));
  rereadBranchLists(queryClient);
}

// The state after an answer that never came. undefined: it could not be read either.
async function readBranches(queryClient: QueryClient, api: StaffApi): Promise<MenuBranch[] | undefined> {
  try {
    const now = await fetchMenuBranches(api);
    await putInLists(queryClient, () => now);
    return now;
  } catch {
    return undefined;
  }
}

// --- Starting and ending ------------------------------------------------------------------------------------------------

export interface PauseMove {
  branchId: number;
  // null: open again now
  length: PauseLength | null;
}

// done: the server's answer; refused: nothing was changed, `error` says why; unanswered: `branch` is how it is now, read again
// (null: it is not there any more, undefined: not known)
export type PauseOutcome = { kind: 'done'; answer: BranchPauseAnswer } | { kind: 'refused'; error: unknown } | { kind: 'unanswered'; branch: PausableBranch | null | undefined };

export function useBranchPause() {
  const api = useStaffApi();
  const queryClient = useQueryClient();
  return useMutation({
    ...AT_ONCE,
    mutationFn: async ({ branchId, length }: PauseMove): Promise<PauseOutcome> => {
      try {
        const answer = length === null ? await endBranchPause(api, branchId) : await startBranchPause(api, branchId, length);
        setServerTime(queryClient, answer.server_time);
        const { status, is_open_now, pause } = answer;
        await putInLists(queryClient, (branches) => branches.map((branch) => (branch.id === branchId ? { ...branch, status, is_open_now, pause } : branch)));
        return { kind: 'done', answer };
      } catch (error) {
        if (!isAnswerLost(error)) return { kind: 'refused', error };
        const branches = await readBranches(queryClient, api);
        return { kind: 'unanswered', branch: branches && (branches.find((branch) => branch.id === branchId) ?? null) };
      }
    },
    onSettled: () => rereadBranchLists(queryClient),
  });
}

// --- The server's clock -------------------------------------------------------------------------------------------------

// Held as how far it is ahead of this device's
const setServerTime = (queryClient: QueryClient, time: string) => queryClient.setQueryData<number>(serverClockKey, Date.parse(time) - Date.now());

// The time at the server, for a part of the screen that is there only while a pause is; null: not known. This device's own clock
// never stands in for it.
export function useServerNow(permissions: readonly string[]): number | null {
  const api = useStaffApi();
  const { data: ahead } = useQuery({
    queryKey: serverClockKey,
    queryFn: async () => Date.parse(await fetchServerTime(api)) - Date.now(),
    enabled: permissions.includes('orders.manage'),
    staleTime: CLOCK_STALE_MS,
    retry: false,
    retryOnMount: false,
    refetchOnWindowFocus: false,
  });
  const [now, setNow] = useState(() => Date.now());
  useEffect(() => {
    const timer = setInterval(() => setNow(Date.now()), TICK_MS);
    return () => clearInterval(timer);
  }, []);
  return ahead === undefined ? null : now + ahead;
}

// --- Reading ------------------------------------------------------------------------------------------------------------

// `refetchInterval` of a list of branches on screen
export const pauseReadInterval = (query: Query<MenuBranch[]>): number | false => (query.state.data?.some(isPaused) ? PAUSE_READ_MS : false);

export interface PausedBranches {
  branches: readonly BranchListItem[];
  // They could not be read again: it may have changed
  stale: boolean;
}

// The paused ones of `branches` (the picker's, with the store's every branch the person sees) for the orders board. `updatedAt`:
// when the orders were read last; a pause set elsewhere is noticed with them.
export function usePausedBranches(branches: readonly BranchListItem[], updatedAt: number): PausedBranches {
  const queryClient = useQueryClient();
  const on = hasPauses(branches);
  const { isError } = useBranchList({ enabled: on, staleTime: PAUSE_READ_MS, refetchInterval: pauseReadInterval });
  useEffect(() => {
    if (!on) return;
    const state = queryClient.getQueryState(boardKeys.branches);
    if (Date.now() - Math.max(state?.dataUpdatedAt ?? 0, state?.errorUpdatedAt ?? 0) >= PAUSE_READ_MS) void queryClient.invalidateQueries({ queryKey: boardKeys.branches }, { cancelRefetch: false });
  }, [on, updatedAt, queryClient]);
  return useMemo(() => ({ branches: branches.filter(isPaused), stale: on && isError }), [branches, on, isError]);
}
