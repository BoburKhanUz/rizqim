import { useRef } from 'react';
import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { fetchStoreEarnings, isStoreEarningsOff, markEarningsPaid, undoEarningsPaid } from '../api/courierEarnings';
import type { StaffApi } from '../api/client';
import { newIdempotencyKey } from '../api/idempotency';
import { isUnansweredDecision } from '../orders/dispatch';
import { useStaffApi } from './context';
import { courierCashKeys } from './courierCash';
import type { ReadOptions } from './dispatch';

const earningsKey = [...courierCashKeys.all, 'store-earnings'] as const;

export function useStoreEarnings(from: string, to: string, options: ReadOptions = {}) {
  const api = useStaffApi();
  return useQuery({
    ...options,
    queryKey: [...earningsKey, from, to],
    queryFn: () => fetchStoreEarnings(api, from, to),
    placeholderData: keepPreviousData,
    retry: (failures, error) => !isStoreEarningsOff(error) && failures < 1,
  });
}

// One confirmation, one key: the same payment sent again after a lost answer goes with the key it had, and is answered as the
// first time
function useEarningsMove<Move, Answer>(send: (api: StaffApi, move: Move, key: string) => Promise<Answer>) {
  const api = useStaffApi();
  const queryClient = useQueryClient();
  const keys = useRef(new Map<string, string>());
  return useMutation({
    // Without a connection it fails at once: held back, it would be sent later on a screen nobody looks at
    networkMode: 'always',
    mutationFn: async (move: Move) => {
      const name = JSON.stringify(move);
      const key = keys.current.get(name) ?? newIdempotencyKey();
      keys.current.set(name, key);
      try {
        const answer = await send(api, move, key);
        keys.current.delete(name);
        return answer;
      } catch (error) {
        if (!isUnansweredDecision(error)) keys.current.delete(name);
        throw error;
      }
    },
    onSettled: () => queryClient.invalidateQueries({ queryKey: earningsKey }),
  });
}

export const useMarkEarningsPaid = () => useEarningsMove(markEarningsPaid);
export const useUndoEarningsPaid = () => useEarningsMove(undoEarningsPaid);
