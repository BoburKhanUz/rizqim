import { useQuery } from '@tanstack/react-query';
import { isAxiosError } from 'axios';
import api from '../services/api';
import { useDebouncedValue } from './useDebouncedValue';
import { isDeliveryRefusalReason, refusalMessage, refusalReasonOf } from '../lib/orderErrors';
import { useLanguageStore } from '../store/languageStore';
import type { LatLng } from '../features/address/types';
import type { ApiErrorBody, ApiResponse, DeliveryQuote, DeliveryRefusalReason } from '../types';

// What the server says delivery to the chosen address costs (GET /delivery/quote, docs/ZONES.md). The app does no fee
// arithmetic of its own: the zone's price (free past its threshold), the minimum order, the time and the branch all come
// from here, and the order is priced by the same quoter when it is placed.
export type DeliveryQuoteState =
  // Nothing to ask: pickup, or no address with a pin yet
  | { status: 'off' }
  // Asked, or the cart changed a moment ago and is about to be asked again
  | { status: 'loading' }
  | { status: 'ready'; quote: DeliveryQuote }
  // The server will not deliver there ("bu manzilga yetkazib berilmaydi"), with the sentence to show
  | { status: 'refused'; reason: DeliveryRefusalReason; message: string; hours?: string | null; storeClosed?: boolean }
  // The store has drawn no zones yet: it keeps its own delivery fee and the radius rule of its branches
  | { status: 'unconfigured' }
  // The quote could not be asked for (offline, a server error, too many requests)
  | { status: 'error' };

type QuoteResult =
  | { kind: 'ready'; quote: DeliveryQuote }
  | { kind: 'refused'; reason: DeliveryRefusalReason; message: string; hours?: string | null; storeClosed?: boolean }
  | { kind: 'unconfigured' };

// A change of the cart is asked after it settled: tapping "+" five times is one request, not five (the quote is rate limited).
const SETTLE_MS = 400;

// A busy backend (503) or a rate limit (429) says when to come back (Retry-After, seconds): the quote is asked again
// then, at most BUSY_RETRIES times and never later than MAX_RETRY_AFTER_MS. Any other failure is retried once.
const BUSY_RETRIES = 3;
const MAX_RETRY_AFTER_MS = 10_000;
const RETRY_MS = 1500;

function busyStatus(error: unknown): boolean {
  const status = isAxiosError(error) ? error.response?.status : undefined;
  return status === 503 || status === 429;
}

function retryAfterMs(error: unknown): number | null {
  const header: unknown = isAxiosError(error) ? error.response?.headers?.['retry-after'] : undefined;
  const seconds = Number(header);
  if (header === undefined || header === null || header === '' || !Number.isFinite(seconds) || seconds < 0) return null;
  return Math.min(Math.max(seconds * 1000, 1000), MAX_RETRY_AFTER_MS);
}

export function shouldRetryQuote(failures: number, error: unknown): boolean {
  if (busyStatus(error)) return failures < BUSY_RETRIES;
  // A refusal (or any other 4xx) is an answer, not a failure; only a request that did not get one is retried (once)
  return failures < 1 && !(isAxiosError(error) && error.response !== undefined && error.response.status < 500);
}

export function quoteRetryDelay(_failures: number, error: unknown): number {
  return (busyStatus(error) ? retryAfterMs(error) : null) ?? RETRY_MS;
}

export async function fetchDeliveryQuote(store: string, point: LatLng, subtotal: number): Promise<QuoteResult> {
  try {
    const { data } = await api.get<ApiResponse<DeliveryQuote>>('/delivery/quote', {
      params: { store, lat: point.lat, lng: point.lng, subtotal },
    });
    return { kind: 'ready', quote: data.data };
  } catch (error) {
    const response = isAxiosError<ApiErrorBody>(error) ? error.response : undefined;
    const reason = response?.status === 422 ? refusalReasonOf(response.data) : undefined;
    if (reason === 'zones_not_configured') return { kind: 'unconfigured' };
    if (isDeliveryRefusalReason(reason)) {
      const data = response?.data?.data;
      const hours = data && !Array.isArray(data) ? data.hours ?? null : null;
      const storeClosed = data && !Array.isArray(data) ? data.store_closed === true : false;
      return { kind: 'refused', reason, hours, storeClosed, message: refusalMessage(reason, null, hours, storeClosed) ?? response?.data?.message ?? useLanguageStore.getState().t('quoteRefusedFallback') };
    }
    throw error;
  }
}

interface Options {
  storeId: string | undefined;
  // The pin of the chosen address; null until the address has one
  point: LatLng | null;
  // The cart total before delivery and discount, in whole so'm
  subtotal: number;
  enabled: boolean;
}

export function useDeliveryQuote({ storeId, point, subtotal, enabled }: Options): DeliveryQuoteState & { retry: () => void } {
  const settled = useDebouncedValue(subtotal, SETTLE_MS);
  const active = enabled && storeId !== undefined && point !== null && subtotal > 0;

  const query = useQuery({
    queryKey: ['delivery-quote', storeId, point?.lat, point?.lng, settled],
    queryFn: () => fetchDeliveryQuote(storeId as string, point as LatLng, settled),
    enabled: active,
    staleTime: 30_000,
    retry: shouldRetryQuote,
    retryDelay: quoteRetryDelay,
  });

  const retry = () => void query.refetch();

  if (!active) return { status: 'off', retry };
  if (settled !== subtotal || query.isPending) return query.isError ? { status: 'error', retry } : { status: 'loading', retry };
  if (query.isError) return { status: 'error', retry };

  const result = query.data;
  if (result?.kind === 'ready') return { status: 'ready', quote: result.quote, retry };
  if (result?.kind === 'refused') return { status: 'refused', reason: result.reason, message: result.message, hours: result.hours, storeClosed: result.storeClosed, retry };
  if (result?.kind === 'unconfigured') return { status: 'unconfigured', retry };
  return { status: 'loading', retry };
}
