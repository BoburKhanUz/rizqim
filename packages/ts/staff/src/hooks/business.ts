import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useRef } from 'react';
import { isStaffApiError } from '../api/errors';
import { newIdempotencyKey } from '../api/idempotency';
import {
  exportReport,
  fetchOwnerAnalytics,
  getCustomRangeProblem,
  toAnalyticsPeriod,
  type DateRange,
  type OwnerAnalytics,
  type ReportExportInput,
  type Timeframe,
} from '../api/analytics';
import {
  fetchInvoices,
  fetchOwnerFinance,
  fetchSubscription,
  initiateTopup,
  requestPayout,
  type InvoicePage,
  type InvoiceQuery,
  type OwnerFinance,
  type PayoutInput,
  type PayoutResult,
  type Subscription,
  type TopupInitiated,
  type TopupInput,
} from '../api/payments';
import { fetchOwnerSettings, saveOwnerSettings, uploadSettingsFile, type UploadedFile } from '../api/settings';
import type { OwnerSettings, OwnerSettingsInput } from '../api/settings';
import { useStaffApi } from './context';
import { staffKeys } from './keys';
import type { MutationExtras, QueryExtras } from './orders';

// --- Store settings --------------------------------------------------------------------------------------------------

export function useOwnerSettings(options: QueryExtras<OwnerSettings | null> = {}) {
  const api = useStaffApi();
  return useQuery({ ...options, queryKey: staffKeys.settings, queryFn: () => fetchOwnerSettings(api) });
}

export function useSaveOwnerSettings(options: MutationExtras<void, OwnerSettingsInput> = {}) {
  const api = useStaffApi();
  const queryClient = useQueryClient();
  return useMutation({
    ...options,
    mutationFn: (input: OwnerSettingsInput) => saveOwnerSettings(api, input),
    onSuccess: (...args) => {
      void queryClient.invalidateQueries({ queryKey: staffKeys.settings });
      return options.onSuccess?.(...args);
    },
  });
}

export function useUploadSettingsFile(options: MutationExtras<UploadedFile, File | Blob> = {}) {
  const api = useStaffApi();
  return useMutation({ ...options, mutationFn: (file: File | Blob) => uploadSettingsFile(api, file) });
}

// --- Payments --------------------------------------------------------------------------------------------------------

// The balances move whenever an order is commissioned or a top-up lands: a screen passes its polling options.
export function useOwnerFinance(options: QueryExtras<OwnerFinance> = {}) {
  const api = useStaffApi();
  return useQuery({ ...options, queryKey: staffKeys.finance, queryFn: () => fetchOwnerFinance(api) });
}

export function useInitiateTopup(options: MutationExtras<TopupInitiated, TopupInput> = {}) {
  const api = useStaffApi();
  return useMutation({ ...options, mutationFn: (input: TopupInput) => initiateTopup(api, input) });
}

// One Idempotency-Key per form attempt: it is kept while the answer is unknown (no response, a server error, 409 "still
// being processed"), so pressing again gives the first answer instead of a second payout. An answer, or a changed form,
// starts a new attempt (the server refuses a key reused for another body).
export function useRequestPayout(options: MutationExtras<PayoutResult, PayoutInput> = {}) {
  const api = useStaffApi();
  const queryClient = useQueryClient();
  const attempt = useRef<{ form: string; key: string } | null>(null);
  return useMutation({
    ...options,
    mutationFn: async (input: PayoutInput) => {
      const form = JSON.stringify(input);
      if (attempt.current?.form !== form) attempt.current = { form, key: newIdempotencyKey() };
      try {
        const result = await requestPayout(api, input, attempt.current.key);
        attempt.current = null;
        return result;
      } catch (err) {
        if (isStaffApiError(err) && err.status < 500 && err.status !== 409) attempt.current = null;
        throw err;
      }
    },
    onSuccess: (...args) => {
      void queryClient.invalidateQueries({ queryKey: staffKeys.finance });
      return options.onSuccess?.(...args);
    },
  });
}

export function useSubscription(options: QueryExtras<Subscription> = {}) {
  const api = useStaffApi();
  return useQuery({ ...options, queryKey: staffKeys.subscription, queryFn: () => fetchSubscription(api) });
}

export function useInvoices(query: InvoiceQuery = {}, options: QueryExtras<InvoicePage> = {}) {
  const api = useStaffApi();
  return useQuery({ ...options, queryKey: staffKeys.invoices(query), queryFn: () => fetchInvoices(api, query) });
}

// --- Analytics and reports -------------------------------------------------------------------------------------------

export const ownerAnalyticsKey = (timeframe: Timeframe, range?: DateRange) =>
  staffKeys.analyticsPeriod(toAnalyticsPeriod(timeframe), timeframe === 'custom' ? range?.start : null, timeframe === 'custom' ? range?.end : null);

// The figures of the analytics and reports screens for a timeframe: ONE request, whatever the size of the store (the
// server aggregates). A custom range that the server would refuse (empty, reversed, over 93 days) is not requested:
// `rangeProblem` says why, for the screen to show.
export function useOwnerAnalytics(timeframe: Timeframe, range?: DateRange, options: QueryExtras<OwnerAnalytics> = {}) {
  const api = useStaffApi();
  const rangeProblem = timeframe === 'custom' ? getCustomRangeProblem(range) : null;
  const query = useQuery({
    enabled: rangeProblem === null,
    ...options,
    queryKey: ownerAnalyticsKey(timeframe, range),
    queryFn: () => fetchOwnerAnalytics(api, timeframe, range),
  });
  return { ...query, rangeProblem };
}

export function useExportReport(options: MutationExtras<string | undefined, ReportExportInput> = {}) {
  const api = useStaffApi();
  return useMutation({ ...options, mutationFn: (input: ReportExportInput) => exportReport(api, input) });
}
