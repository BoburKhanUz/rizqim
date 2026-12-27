import { useEffect, useRef } from 'react';
import { useQuery } from '@tanstack/react-query';
import { isAxiosError } from 'axios';
import api from '../services/api';
import { useDebouncedValue } from './useDebouncedValue';
import { quoteRetryDelay, shouldRetryQuote } from './useDeliveryQuote';
import { describeOrderFailure } from '../lib/orderErrors';
import type { ApiErrorBody, ApiResponse, CheckoutPreview } from '../types';

// What the order would cost, asked from the server (POST /orders/preview): the items at the menu's prices, the promo
// code's discount (with its cap and minimum), the delivery fee, the branch's packaging lines and the total. The same
// code prices the order when it is placed, so the cart does no total arithmetic of its own: it shows this total, checks
// the cashback balance against it and sends it back as `expected_total`. Nothing can be ordered without it.

// The cart as the preview is asked for it: the fields of POST /orders that decide the total
export interface CheckoutPreviewRequest {
  store_id: number;
  items: unknown[];
  type: 'delivery' | 'pickup';
  branch_id: number | null;
  latitude: number | null;
  longitude: number | null;
  promo_code: string | null;
  pickup_at?: string;
}

export type CheckoutPreviewState =
  // Nothing to ask yet (no way to get the order, no address pin, no branch) or the cart cannot be ordered anyway
  | { status: 'off' }
  // Asked, or the cart changed a moment ago and is about to be asked again
  | { status: 'loading' }
  | { status: 'ready'; preview: CheckoutPreview }
  // The server would refuse this order (a dish sold out, the promo code no longer applies, the store closed...)
  | { status: 'refused'; refusal: PreviewRefusal }
  // The preview could not be asked for (offline, a server error, too many requests)
  | { status: 'error' };

export interface PreviewRefusal {
  // A sentence the customer can act on
  message: string;
  // The promo code is what was refused (`errors.promo_code`), with the server's sentence about it
  promoMessage: string | null;
  // The menu, or the delivery quote, should be asked for again
  refreshMenu: boolean;
  refreshQuote: boolean;
}

type PreviewResult = { kind: 'ready'; preview: CheckoutPreview } | { kind: 'refused'; refusal: PreviewRefusal };

// A change of the cart is asked after it settled: tapping "+" five times is one request, not five
const SETTLE_MS = 400;

function isPreview(value: unknown): value is CheckoutPreview {
  if (typeof value !== 'object' || value === null) return false;
  const preview = value as Partial<Record<keyof CheckoutPreview, unknown>>;
  const isMoney = (amount: unknown) => (typeof amount === 'string' || typeof amount === 'number') && Number.isFinite(Number(amount));
  return isMoney(preview.total) && isMoney(preview.subtotal) && isMoney(preview.discount) && isMoney(preview.delivery_price)
    && isMoney(preview.packaging_amount) && Array.isArray(preview.packaging_lines);
}

export async function fetchCheckoutPreview(body: CheckoutPreviewRequest): Promise<PreviewResult> {
  try {
    const { data } = await api.post<ApiResponse<CheckoutPreview>>('/orders/preview', body);
    // An answer that is not a preview is never read as a total
    if (!isPreview(data?.data)) throw new Error('The checkout preview has an unexpected shape');
    return { kind: 'ready', preview: data.data };
  } catch (error) {
    const response = isAxiosError<ApiErrorBody>(error) ? error.response : undefined;
    // A refusal is an answer about this cart (400, 422...); a busy or broken server is not
    if (response && response.status >= 400 && response.status < 500 && response.status !== 408 && response.status !== 429) {
      const failure = describeOrderFailure(error);
      const promoErrors = response.status === 422 ? response.data?.errors?.promo_code : undefined;
      const promoMessage = promoErrors ? ((Array.isArray(promoErrors) ? promoErrors[0] : promoErrors) || response.data?.message || failure.message) : null;
      return {
        kind: 'refused',
        refusal: { message: failure.message, promoMessage, refreshMenu: failure.refreshMenu, refreshQuote: failure.refreshQuote },
      };
    }
    throw error;
  }
}

// `onRefused` is told each refusal once, when it arrives (to drop a promo code, to ask for the menu again).
export function useCheckoutPreview(
  request: CheckoutPreviewRequest | null,
  onRefused?: (refusal: PreviewRefusal) => void,
): CheckoutPreviewState & { retry: () => void } {
  // The request as text: the key of the question, and what "the cart changed" means. Only a change of the lines waits
  // to settle (a burst of +/- taps); another way to get the order, another address or promo code is asked at once
  const linesKey = request === null ? null : JSON.stringify(request.items);
  const settledLines = useDebouncedValue(linesKey, SETTLE_MS);
  const key = request === null ? null : JSON.stringify(request);
  const settled = request === null || settledLines === null ? null : JSON.stringify({ ...request, items: JSON.parse(settledLines) as unknown[] });
  const active = key !== null;

  const onRefusedRef = useRef(onRefused);
  useEffect(() => {
    onRefusedRef.current = onRefused;
  }, [onRefused]);

  const query = useQuery({
    queryKey: ['checkout-preview', settled],
    queryFn: async () => {
      const result = await fetchCheckoutPreview(JSON.parse(settled as string) as CheckoutPreviewRequest);
      if (result.kind === 'refused') onRefusedRef.current?.(result.refusal);
      return result;
    },
    enabled: active && settled !== null,
    // Prices, stock and packaging rules change on the server: a cart come back to is priced again
    staleTime: 0,
    gcTime: 0,
    retry: shouldRetryQuote,
    retryDelay: quoteRetryDelay,
  });

  const retry = () => void query.refetch();

  if (!active) return { status: 'off', retry };
  // The answer on screen must be the one for the cart on screen: anything else is a wait
  if (settled !== key || query.isPending || query.isFetching) return query.isError && !query.isFetching ? { status: 'error', retry } : { status: 'loading', retry };
  if (query.isError) return { status: 'error', retry };

  const result = query.data;
  if (result?.kind === 'ready') return { status: 'ready', preview: result.preview, retry };
  if (result?.kind === 'refused') return { status: 'refused', refusal: result.refusal, retry };
  return { status: 'loading', retry };
}
