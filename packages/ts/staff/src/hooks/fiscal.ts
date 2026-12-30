import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import {
  fetchFiscalManualPhoto,
  fetchFiscalReadiness,
  fetchFiscalRebuildPreview,
  fetchFiscalReceipt,
  fetchFiscalReceipts,
  fetchFiscalSettings,
  fetchOfdMarketplaceCard,
  markFiscalReceiptManual,
  retryFiscalReceipt,
  saveFiscalSettings,
  saveProductFiscal,
  type FiscalReadiness,
  type FiscalRebuildPreview,
  type FiscalReceipt,
  type FiscalRetryAnswer,
  type FiscalReceiptsPage,
  type FiscalReceiptsQuery,
  type FiscalSettingsInput,
  type FiscalSettingsView,
  type ManualMarkInput,
  type OfdMarketplaceCardAnswer,
} from '../api/fiscal';
import type { ProductFiscalInput } from '../api/menu';
import type { Product } from '../types';
import { useStaffApi } from './context';
import { AT_ONCE, withActionKey } from './dispatch';
import { staffKeys } from './keys';
import type { MutationExtras, QueryExtras } from './orders';

// Fiscal setup and receipts (P3-11, P3-14) of the partner web. Keys sit under ['owner', 'fiscal'].
export const fiscalKeys = {
  all: ['owner', 'fiscal'] as const,
  readiness: ['owner', 'fiscal', 'readiness'] as const,
  settings: ['owner', 'fiscal', 'settings'] as const,
  ofdMarketplace: ['owner', 'fiscal', 'ofd-marketplace'] as const,
  receipts: (query: FiscalReceiptsQuery) => ['owner', 'fiscal', 'receipts', query] as const,
  allReceipts: ['owner', 'fiscal', 'receipts'] as const,
  receipt: (uuid: string) => ['owner', 'fiscal', 'receipt', uuid] as const,
  manualPhoto: (uuid: string) => ['owner', 'fiscal', 'manual-photo', uuid] as const,
  rebuildPreview: (uuid: string) => ['owner', 'fiscal', 'rebuild-preview', uuid] as const,
};

export function useFiscalReadiness(options: QueryExtras<FiscalReadiness> = {}) {
  const api = useStaffApi();
  return useQuery({ ...options, queryKey: fiscalKeys.readiness, queryFn: () => fetchFiscalReadiness(api) });
}

// Wave F: the store's readiness for RIZQIM's own OFD receipts (read only)
export function useOfdMarketplaceCard(options: QueryExtras<OfdMarketplaceCardAnswer> = {}) {
  const api = useStaffApi();
  return useQuery({ ...options, queryKey: fiscalKeys.ofdMarketplace, queryFn: () => fetchOfdMarketplaceCard(api) });
}

export function useFiscalSettings(options: QueryExtras<FiscalSettingsView> = {}) {
  const api = useStaffApi();
  return useQuery({ ...options, queryKey: fiscalKeys.settings, queryFn: () => fetchFiscalSettings(api) });
}

// A save changes what is "ready" too (a charge code filled in, the TIN set)
export function useSaveFiscalSettings(options: MutationExtras<FiscalSettingsView, FiscalSettingsInput> = {}) {
  const api = useStaffApi();
  const queryClient = useQueryClient();
  return useMutation({
    ...options,
    mutationFn: (input: FiscalSettingsInput) => saveFiscalSettings(api, input),
    onSuccess: (...args) => {
      queryClient.setQueryData(fiscalKeys.settings, args[0]);
      void queryClient.invalidateQueries({ queryKey: fiscalKeys.readiness });
      return options.onSuccess?.(...args);
    },
  });
}

// Pages of receipts: the previous page stays while the next one loads
export function useFiscalReceipts(query: FiscalReceiptsQuery = {}, options: QueryExtras<FiscalReceiptsPage> = {}) {
  const api = useStaffApi();
  return useQuery({ placeholderData: keepPreviousData, ...options, queryKey: fiscalKeys.receipts(query), queryFn: () => fetchFiscalReceipts(api, query) });
}

export function useFiscalReceipt(uuid: string | null, options: QueryExtras<FiscalReceipt> = {}) {
  const api = useStaffApi();
  return useQuery({
    ...options,
    enabled: uuid !== null && options.enabled !== false,
    queryKey: fiscalKeys.receipt(uuid ?? ''),
    queryFn: () => fetchFiscalReceipt(api, uuid as string),
  });
}

// "Qayta yuborish" of a pending or failed receipt: the lists and the receipt itself are read again
export function useRetryFiscalReceipt(options: MutationExtras<FiscalRetryAnswer, string | { uuid: string; acceptRegimeChange: boolean }> = {}) {
  const api = useStaffApi();
  const queryClient = useQueryClient();
  return useMutation({
    ...options,
    mutationFn: (input: string | { uuid: string; acceptRegimeChange: boolean }) => (typeof input === 'string' ? retryFiscalReceipt(api, input) : retryFiscalReceipt(api, input.uuid, input.acceptRegimeChange)),
    onSuccess: (...args) => {
      void queryClient.invalidateQueries({ queryKey: fiscalKeys.allReceipts });
      queryClient.setQueryData(fiscalKeys.receipt(args[0].receipt.uuid), args[0].receipt);
      return options.onSuccess?.(...args);
    },
  });
}

// "Eski / Yangi" before a refused receipt goes again. Never an old copy: the person comes back to it from the product they have
// just put right.
export function useFiscalRebuildPreview(uuid: string, options: QueryExtras<FiscalRebuildPreview> = {}) {
  const api = useStaffApi();
  return useQuery({ ...options, staleTime: 0, gcTime: 0, queryKey: fiscalKeys.rebuildPreview(uuid), queryFn: () => fetchFiscalRebuildPreview(api, uuid) });
}

// The photo of a receipt marked by hand; it never changes, and is not kept once its receipt is closed
export function useFiscalManualPhoto(uuid: string, options: QueryExtras<Blob> = {}) {
  const api = useStaffApi();
  return useQuery({ ...options, staleTime: Infinity, gcTime: 0, queryKey: fiscalKeys.manualPhoto(uuid), queryFn: () => fetchFiscalManualPhoto(api, uuid) });
}

// "Chek boshqa kassada chiqarilgan". One Idempotency-Key per mark: pressing again after an answer that never came, also in a form
// opened anew, repeats the same request. Whatever the answer, the receipt is read again: a refusal may mean that it is registered.
export function useMarkFiscalReceiptManual(uuid: string, options: MutationExtras<FiscalReceipt, ManualMarkInput> = {}) {
  const api = useStaffApi();
  const queryClient = useQueryClient();
  return useMutation({
    ...options,
    ...AT_ONCE,
    mutationFn: (input: ManualMarkInput) => {
      const { photo, ...fields } = input;
      // A File has no words of its own in JSON
      const intent = ['fiscal-manual', uuid, fields, photo ? [photo.name, photo.size, photo.lastModified] : null];
      return withActionKey(queryClient, intent, (key) => markFiscalReceiptManual(api, uuid, input, key));
    },
    onSuccess: (...args) => {
      queryClient.setQueryData(fiscalKeys.receipt(uuid), args[0]);
      return options.onSuccess?.(...args);
    },
    onSettled: (...args) => {
      void queryClient.invalidateQueries({ queryKey: fiscalKeys.allReceipts });
      if (args[1]) void queryClient.invalidateQueries({ queryKey: fiscalKeys.receipt(uuid) });
      return options.onSettled?.(...args);
    },
  });
}

// Writes the fiscal fields of one product (kind, MXIK, package code, VAT) and nothing else (PATCH /owner/products/{id}/fiscal,
// P3-26). The menu and the readiness list are read again.
export function useSaveProductFiscal(options: MutationExtras<Product, { product: Pick<Product, 'id'>; fiscal: ProductFiscalInput }> = {}) {
  const api = useStaffApi();
  const queryClient = useQueryClient();
  return useMutation({
    ...options,
    mutationFn: ({ product, fiscal }: { product: Pick<Product, 'id'>; fiscal: ProductFiscalInput }) => saveProductFiscal(api, product.id, fiscal),
    onSuccess: (...args) => {
      void queryClient.invalidateQueries({ queryKey: staffKeys.products });
      void queryClient.invalidateQueries({ queryKey: fiscalKeys.readiness });
      return options.onSuccess?.(...args);
    },
  });
}
