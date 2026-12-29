import { isAxiosError } from 'axios';
import { normalizePaymentMethod } from '@rizqim/staff';
import { platform } from '../platform';
import api from '../services/api';
import { logApiError } from './apiError';
import { refusalReasonOf } from './orderErrors';
import type { TranslationKey } from '../store/languageStore';
import type { ApiErrorBody, ApiResponse, Order, OrderPaymentLink } from '../types';

// Paying an online order after its payment page was closed (audit au4 F2): the checkout link is asked from the server
// again (POST /orders/{uuid}/payment-link) and opened. The server decides whether the order can still be paid.

const ONLINE_METHODS = ['click', 'payme', 'paylov'];

export function isOnlinePaymentMethod(method: string | null | undefined): boolean {
  const known = normalizePaymentMethod(method);
  return known !== null && ONLINE_METHODS.includes(known);
}

// Whether the order still waits for its online payment: the "To'lash" button is offered. An order cancelled as unpaid
// (CancelUnpaidOnlineOrdersJob), rejected or refunded has none, nor has a paid one.
export function isAwaitingOnlinePayment(order: Pick<Order, 'status' | 'payment_status' | 'payment_method'>): boolean {
  return isOnlinePaymentMethod(order.payment_method)
    && (order.payment_status === 'pending' || order.payment_status === 'failed')
    && order.status !== 'canceled' && order.status !== 'rejected' && order.status !== 'refunded' && order.status !== 'delivered';
}

// Paid online and still new: the money came while the store was closed, and the store decides (App\Services\Order\PaymentWindow)
export function isPaidUndecided(order: Pick<Order, 'status' | 'payment_status' | 'payment_method'>): boolean {
  return order.status === 'new' && order.payment_status === 'paid' && isOnlinePaymentMethod(order.payment_method);
}

const REFUSALS: Record<string, TranslationKey> = {
  payment_expired: 'orderPayExpired',
  already_paid: 'orderPayAlreadyPaid',
  order_closed: 'orderPayClosed',
  not_online_payment: 'orderPayClosed',
  payment_in_progress: 'orderPayInProgress',
  payment_unavailable: 'orderPayUnavailable',
};

export type PayOrderResult =
  | { ok: true }
  // `stale`: the order is not what the list shows any more (paid, cancelled, expired): load the orders again
  | { ok: false; messageKey: TranslationKey; stale: boolean };

export async function payOrder(orderUuid: string): Promise<PayOrderResult> {
  try {
    const { data } = await api.post<ApiResponse<OrderPaymentLink>>(`/orders/${orderUuid}/payment-link`);
    const url = data?.data?.payment_url;
    // Only ever the provider's checkout page (https; the installed app opens nothing else)
    if (typeof url !== 'string' || !/^https:\/\//i.test(url)) return { ok: false, messageKey: 'orderPayFailed', stale: false };
    platform.openPayment(url);
    return { ok: true };
  } catch (error) {
    logApiError('Failed to get the payment link:', error);
    const response = isAxiosError<ApiErrorBody>(error) ? error.response : undefined;
    const reason = response?.status === 422 ? refusalReasonOf(response.data) : undefined;
    const messageKey = reason ? REFUSALS[reason] : undefined;
    if (messageKey) return { ok: false, messageKey, stale: reason !== 'payment_unavailable' };
    return { ok: false, messageKey: 'orderPayFailed', stale: response?.status === 404 };
  }
}
