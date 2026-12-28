import { useCallback, useEffect } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import { cashLimitRefusal, rereadCashNumbers, setCashKept, useCashKept, useMyPermissions } from '@rizqim/staff';
import { useCourierCashStore } from '../store/courierCashStore';

const NOTHING: readonly string[] = [];

// Phase 7 (K2): whether the couriers' cash is part of the staff screens. False until something the server says anyway tells
// that it keeps the cash (@rizqim/staff hooks/cashKept.ts), so a store without it is asked nothing new.
export function useKeptCash() {
  const queryClient = useQueryClient();
  const known = useCashKept();
  const { kept: remembered, remember } = useCourierCashStore();
  useEffect(() => {
    if (known !== undefined && known !== remembered) remember(known);
  }, [known, remembered, remember]);

  // A refused move of an order: `cash_limit` says that the cash is kept, and what is due
  const limitOf = useCallback(
    (error: unknown) => {
      const limit = cashLimitRefusal(error);
      if (limit) setCashKept(queryClient, true);
      return limit;
    },
    [queryClient],
  );
  // An order moved: the courier's numbers moved with it
  const reread = useCallback(() => void rereadCashNumbers(queryClient), [queryClient]);
  return { kept: known ?? remembered, limitOf, reread };
}

// The same for a person of the store, with what they may do. Their permissions are read only where the cash is kept.
export function useStaffCash(enabled = true) {
  const cash = useKeptCash();
  const permissions: readonly string[] | undefined = useMyPermissions({ enabled: enabled && cash.kept }).data?.permissions;
  // `asked`: the permissions are known, so what is missing among them is really not theirs
  return { ...cash, permissions: permissions ?? NOTHING, asked: permissions !== undefined };
}
