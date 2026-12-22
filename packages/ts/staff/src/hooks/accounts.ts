import { useRef } from 'react';
import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import {
  createCustomerAccount,
  fetchAccountStatement,
  fetchCustomerAccount,
  fetchCustomerAccounts,
  fetchDebtors,
  updateCustomerAccount,
  fetchAccountReminder,
  sendAccountReminder,
  type AccountDetail,
  type AccountReminder,
  type ReminderSent,
  type AccountStatement,
  type CustomerAccount,
  type CustomerAccountInput,
  type CustomerAccountPatch,
  type CustomerAccounts,
  type CustomerAccountsQuery,
  type Debtors,
} from '../api/accounts';
import { isStaffApiError } from '../api/errors';
import { newIdempotencyKey } from '../api/idempotency';
import { useStaffApi } from './context';
import type { MutationExtras, QueryExtras } from './orders';

// Customer accounts (nasiya, P3-17) and the debtors list. Used by the partner web and the Mini App ("Qarzdorlar").
export const accountKeys = {
  all: ['pos', 'customer-accounts'] as const,
  list: (query: CustomerAccountsQuery) => ['pos', 'customer-accounts', 'list', query] as const,
  debtors: ['pos', 'customer-accounts', 'debtors'] as const,
  detail: (uuid: string) => ['pos', 'customer-accounts', 'detail', uuid] as const,
  reminder: (uuid: string, branchId: number | null) => ['pos', 'customer-accounts', 'reminder', uuid, branchId] as const,
  statement: (uuid: string, range: { from?: string; to?: string }) => ['pos', 'customer-accounts', 'statement', uuid, range.from ?? null, range.to ?? null] as const,
};

export function useCustomerAccounts(query: CustomerAccountsQuery = {}, options: QueryExtras<CustomerAccounts> = {}) {
  const api = useStaffApi();
  return useQuery({ placeholderData: keepPreviousData, ...options, queryKey: accountKeys.list(query), queryFn: () => fetchCustomerAccounts(api, query) });
}

export function useDebtors(options: QueryExtras<Debtors> = {}) {
  const api = useStaffApi();
  return useQuery({ ...options, queryKey: accountKeys.debtors, queryFn: () => fetchDebtors(api) });
}

export function useCustomerAccount(uuid: string | null, options: QueryExtras<AccountDetail> = {}) {
  const api = useStaffApi();
  return useQuery({
    ...options,
    enabled: uuid !== null && options.enabled !== false,
    queryKey: accountKeys.detail(uuid ?? ''),
    queryFn: () => fetchCustomerAccount(api, uuid as string),
  });
}

export function useAccountStatement(uuid: string | null, range: { from?: string; to?: string } = {}, options: QueryExtras<AccountStatement> = {}) {
  const api = useStaffApi();
  return useQuery({
    ...options,
    enabled: uuid !== null && options.enabled !== false,
    queryKey: accountKeys.statement(uuid ?? '', range),
    queryFn: () => fetchAccountStatement(api, uuid as string, range),
  });
}

function useAccountMutation<TData, TVariables>(mutationFn: (variables: TVariables) => Promise<TData>, options: MutationExtras<TData, TVariables>) {
  const queryClient = useQueryClient();
  return useMutation({
    ...options,
    mutationFn,
    onSuccess: (...args) => {
      void queryClient.invalidateQueries({ queryKey: accountKeys.all });
      return options.onSuccess?.(...args);
    },
  });
}

export function useCreateCustomerAccount(options: MutationExtras<CustomerAccount, CustomerAccountInput> = {}) {
  const api = useStaffApi();
  return useAccountMutation((input: CustomerAccountInput) => createCustomerAccount(api, input), options);
}

export function useUpdateCustomerAccount(options: MutationExtras<CustomerAccount, { uuid: string; patch: CustomerAccountPatch }> = {}) {
  const api = useStaffApi();
  return useAccountMutation(({ uuid, patch }: { uuid: string; patch: CustomerAccountPatch }) => updateCustomerAccount(api, uuid, patch), options);
}

// The preview of the reminder. It goes stale by the clock (quiet hours, cooldown), so it is read again every time it opens
// and after a send, and never kept.
export function useAccountReminder(uuid: string | null, branchId: number | null = null, options: QueryExtras<AccountReminder> = {}) {
  const api = useStaffApi();
  return useQuery({
    ...options,
    staleTime: 0,
    gcTime: 0,
    refetchOnMount: 'always',
    enabled: uuid !== null && options.enabled !== false,
    queryKey: accountKeys.reminder(uuid ?? '', branchId),
    queryFn: () => fetchAccountReminder(api, uuid as string, branchId),
  });
}

// One Idempotency-Key per send: it is kept when the answer was lost (no response, a server error, 409 "still being processed"),
// so pressing again gives the first answer instead of a second message. Any other answer ends it.
export function useSendAccountReminder(options: MutationExtras<ReminderSent, { uuid: string; branchId?: number | null }> = {}) {
  const api = useStaffApi();
  const queryClient = useQueryClient();
  const keys = useRef(new Map<string, string>());
  return useMutation({
    ...options,
    mutationFn: async ({ uuid, branchId }: { uuid: string; branchId?: number | null }) => {
      const action = `${uuid}:${branchId ?? ''}`;
      const key = keys.current.get(action) ?? newIdempotencyKey();
      keys.current.set(action, key);
      try {
        const sent = await sendAccountReminder(api, uuid, branchId, key);
        keys.current.delete(action);
        return sent;
      } catch (err) {
        if (isStaffApiError(err) && err.status < 500 && err.status !== 409) keys.current.delete(action);
        throw err;
      }
    },
    // The preview and the account's `last_reminded_at` changed, sent or refused
    onSettled: (...args) => {
      void queryClient.invalidateQueries({ queryKey: accountKeys.all });
      return options.onSettled?.(...args);
    },
  });
}
