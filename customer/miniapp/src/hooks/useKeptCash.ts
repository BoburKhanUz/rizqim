import { useCallback, useEffect } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import { cashLimitRefusal, rereadCashNumbers, setCashKept, useCashKept, useCourierApp, useMyPermissions, useOwnCash } from '@rizqim/staff';
import { useCourierCashStore } from '../store/courierCashStore';

const NOTHING: readonly string[] = [];

// Phase 7 (K2): whether the couriers' cash is part of the staff screens. The server keeps it for every store with the courier
// app on (@rizqim/staff hooks/cashKept.ts). "Yes" is remembered on the device; "no" only until the next launch, so a store that
// switches the app on later gets the screens too. `unknown`: neither is there, and one question may be asked, by the first screen
// that needs it (useStaffCash, useCourierCash): a store without the app answers it once per launch.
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
  return { kept: known ?? remembered, unknown: known === undefined && !remembered, limitOf, reread };
}

// The same for a person of the store, with what they may do. The question is whether the store uses the courier app. Their permissions are read only where the cash is kept.
export function useStaffCash(enabled = true) {
  const cash = useKeptCash();
  const app = useCourierApp(null, { enabled: enabled && cash.unknown });
  const permissions: readonly string[] | undefined = useMyPermissions({ enabled: enabled && cash.kept }).data?.permissions;
  // `asked`: the permissions are known, so what is missing among them is really not theirs
  return { ...cash, app, permissions: permissions ?? NOTHING, asked: permissions !== undefined };
}

// The same for the courier: the question is their own account, which is on the screen anyway where the cash is kept
export function useCourierCash() {
  const cash = useKeptCash();
  useOwnCash({ enabled: cash.unknown });
  return cash;
}
