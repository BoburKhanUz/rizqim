import { isAxiosError } from 'axios';
import { formatMoney } from './format';
import { toAmount } from './money';
import type { ApiErrorBody, DeliveryRefusalReason } from '../types';
import type { CheckoutErrorCode } from './analytics';
import { useLanguageStore, type TranslationKey } from '../store/languageStore';

// What to tell the customer when the server refuses a delivery quote or an order. The server's own messages are Uzbek and
// fit to show for the domain refusals (`data.reason`, 422 `errors`); what is not (Laravel's English defaults, a
// bare "Server Error", a dropped connection) is replaced here by a clear sentence, never shown raw.
// Round X2: the app's own sentences are said in its language (uz, ru, en: lib/checkoutMessages.ts), read when the
// message is asked for.
const t = (key: TranslationKey, replacements?: Record<string, string | number>) => useLanguageStore.getState().t(key, replacements);

export function belowMinimumMessage(minOrderAmount: string | number | null | undefined): string {
  return minOrderAmount === null || minOrderAmount === undefined
    ? t('orderErrBelowMinimum')
    : t('orderErrBelowMinimumAmount', { amount: formatMoney(toAmount(minOrderAmount)) });
}

// The refusal reasons that make a delivery address unusable, with the sentence for each. `hours`: "09:00–18:00" of a
// branch that is closed at this hour (`data.hours` of the refusal); `storeClosed`: no branch of the store works
// (`data.store_closed`), so it is not about the address at all.
export function refusalMessage(reason: string | undefined, minOrderAmount?: string | null, hours?: string | null, storeClosed?: boolean): string | null {
  switch (reason as DeliveryRefusalReason | undefined) {
    case 'outside_zone':
    case 'branch_outside_zone':
      return t('orderErrOutsideZone');
    case 'branch_closed':
      if (storeClosed) return t('orderErrStoreClosed');
      return hours ? t('orderErrBranchClosedHours', { hours }) : t('orderErrBranchClosed');
    case 'below_minimum_order':
      return belowMinimumMessage(minOrderAmount);
    default:
      return null;
  }
}

export function isDeliveryRefusalReason(reason: unknown): reason is DeliveryRefusalReason {
  return reason === 'outside_zone' || reason === 'zones_not_configured' || reason === 'branch_closed' || reason === 'branch_outside_zone' || reason === 'below_minimum_order';
}

// The reason of a refusal body (`data.reason`), if it has one.
export function refusalReasonOf(body: ApiErrorBody | undefined): string | undefined {
  const data = body?.data;
  return data && !Array.isArray(data) && typeof data.reason === 'string' ? data.reason : undefined;
}

// Laravel's English defaults and framework messages: not for the customer.
function isGenericEnglish(text: string): boolean {
  return /^(the given data was invalid|server error|unauthenticated|this action is unauthorized|too many attempts|error occurred)/i.test(text) || /^the .+ (field|must|is required)/i.test(text);
}

// The first message of a 422's `errors`, `items*` first (they are the dish-level ones: sold out, modifiers, quantity).
function firstFieldError(body: ApiErrorBody | undefined): string | undefined {
  const errors = body?.errors;
  if (!errors) return undefined;
  const fields = Object.keys(errors).sort((a, b) => Number(b.startsWith('items')) - Number(a.startsWith('items')));
  for (const field of fields) {
    const messages = errors[field];
    const first = Array.isArray(messages) ? messages[0] : messages;
    if (typeof first === 'string' && first.trim() !== '' && !isGenericEnglish(first)) return first;
  }
  return undefined;
}

// Whether the dishes the customer sees may be out of date: the menu and its availability are asked for again.
// The server's wording (CreateOrderAction) and the one before it: the app may be newer than the server.
const MENU_TROUBLE = /tugadi|tugagan|mavjud emas|sotilmaydi|savatdan olib tashlang|savatdagi sonini|savatni yangilang|menyu|qoldi/i;

export interface OrderFailure {
  message: string;
  // The refusal is about the menu (sold out, stopped, changed): refresh it so the cart shows what is wrong
  refreshMenu: boolean;
  // The refusal is about the delivery address / zone: ask for the quote again
  refreshQuote: boolean;
}

// The sentence for a failed POST /orders.
export function describeOrderFailure(error: unknown): OrderFailure {
  const response = isAxiosError<ApiErrorBody>(error) ? error.response : undefined;
  const failure = (message: string, flags: Partial<Omit<OrderFailure, 'message'>> = {}): OrderFailure => ({
    message,
    refreshMenu: false,
    refreshQuote: false,
    ...flags,
  });

  if (!response) {
    return failure(t('orderErrNoConnection'));
  }

  const body = response.data;
  const reason = refusalReasonOf(body);
  const data = body?.data && !Array.isArray(body.data) ? body.data : undefined;
  const byReason = refusalMessage(reason, data?.min_order_amount, data?.hours, data?.store_closed);
  if (byReason) return failure(byReason, { refreshQuote: true });

  const { status } = response;
  if (status === 409) return failure(t('orderErrInProgress'));
  if (status === 429) return failure(t('orderErrTooMany'));
  if (status >= 500) return failure(t('orderErrServer'));

  const fieldError = status === 422 ? firstFieldError(body) : undefined;
  const text = fieldError ?? (typeof body?.message === 'string' && !isGenericEnglish(body.message) ? body.message : undefined);

  if (text && /yetkazib berish hududidan tashqarida/i.test(text)) return failure(t('orderErrOutsideZone'), { refreshQuote: true });
  if (text && /not found or unavailable/i.test(text)) return failure(t('orderErrMenuChanged'), { refreshMenu: true });
  if (text) return failure(text, { refreshMenu: MENU_TROUBLE.test(text) });

  return failure(t('orderErrGeneric'));
}

// Wave P (analytics): the `checkout_error` code of a refusal, by its reason (docs/API.md "Analitika hodisalari").
export function checkoutErrorCodeOfReason(reason: string | undefined): CheckoutErrorCode | null {
  switch (reason) {
    case 'outside_zone':
    case 'branch_outside_zone':
      return 'out_of_zone';
    case 'branch_closed':
      return 'store_closed';
    case 'below_minimum_order':
      return 'min_order';
    default:
      return null;
  }
}

/**
 * The analytics code of a delivery quote that stops the order: refused (by its reason) or failed. A quote still being
 * asked for is a wait, not an error: null.
 */
export function checkoutErrorCodeOfQuote(quote: { status: string; reason?: string }): CheckoutErrorCode | null {
  if (quote.status === 'refused') return checkoutErrorCodeOfReason(quote.reason) ?? 'out_of_zone';
  if (quote.status === 'error') return 'network';
  return null;
}

// ...and of a failed POST /orders: only the kind of failure, never the server's text.
export function checkoutErrorCode(error: unknown): CheckoutErrorCode {
  const response = isAxiosError<ApiErrorBody>(error) ? error.response : undefined;
  if (!response) return 'network';
  const byReason = checkoutErrorCodeOfReason(refusalReasonOf(response.data));
  if (byReason) return byReason;
  const { status } = response;
  if (status === 408 || status === 429 || status >= 500) return 'network';
  if (status === 402 || response.data?.errors?.payment_method) return 'payment';
  const failure = describeOrderFailure(error);
  if (failure.refreshQuote) return 'out_of_zone';
  if (failure.refreshMenu) return 'item_unavailable';
  return 'validation';
}
