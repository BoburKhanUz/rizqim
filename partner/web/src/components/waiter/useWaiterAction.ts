'use client';

import { useCallback, useEffect, useRef, useState } from 'react';
import { forgetPosAttempts, hasPendingPosAttempt, posProblemOf, useStaffApi } from '@rizqim/staff';

export interface WaiterFailure {
  message: string;
  // Set when the answer was lost: the very same action again (the data layer repeats the same request)
  retry: (() => void) | null;
}

// Runs one POS action of a screen at a time. `action` must be a closure over fixed variables: "Qayta urinish" calls it
// again unchanged, so the client sends the same Idempotency-Key, version and body. While the outcome of an action is
// unknown the screen stays locked (`locked`): a changed or repeated entry could otherwise apply twice.
export function useWaiterAction(orderUuid?: string) {
  const api = useStaffApi();
  const [busy, setBusy] = useState(false);
  const [failure, setFailure] = useState<WaiterFailure | null>(null);
  const gone = useRef(false);
  useEffect(() => {
    gone.current = false;
    return () => {
      gone.current = true;
    };
  }, []);

  const run = useCallback(async (action: () => Promise<void>): Promise<void> => {
    const attempt = async () => {
      setBusy(true);
      setFailure(null);
      try {
        await action();
      } catch (err) {
        // Lost after the screen was left: nobody could repeat it, and it must not lock the order on the next visit
        if (gone.current) forgetPosAttempts(api, orderUuid);
        const problem = posProblemOf(err);
        setFailure({ message: problem.message, retry: problem.retrySame ? () => void attempt() : null });
      } finally {
        setBusy(false);
      }
    };
    await attempt();
  }, [api, orderUuid]);

  const unresolved = failure?.retry != null || (!busy && hasPendingPosAttempt(api, orderUuid));
  return { busy, failure, run, unresolved, locked: busy || unresolved, clear: useCallback(() => setFailure(null), []) };
}

export type WaiterAction = ReturnType<typeof useWaiterAction>;
