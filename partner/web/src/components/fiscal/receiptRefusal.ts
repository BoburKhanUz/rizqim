import { formatMoney, type Language } from '@rizqim/ui';
import { getApiErrorStatus, isStaffApiError } from '@rizqim/staff';
import type { MessageKey, Translate } from '@/i18n';
import { isMessageKey } from '@/i18n';
import { errorText, reasonOf } from '../management/errors';

// What the server's refusals about a refused receipt mean, in the panel's language (data.reason; App\Domain\Fiscal\
// FiscalException). A reason that is not here is told in the server's own words.

// The receipt is not one to send or mark any more: there is nothing to try again
const FINAL = ['already_issued', 'receipt_withdrawn', 'platform_receipt'];
export const isFinalRefusal = (reason: string | null | undefined): boolean => FINAL.includes(reason ?? '');

// These name the line or the field that is wrong, which only the server knows: its words stand beside ours
const WITH_DETAIL = ['mxik_missing', 'invalid_document', 'original_receipt_invalid'];

export const dataOf = (error: unknown): Record<string, unknown> => {
  const body = isStaffApiError(error) ? (error.body as { data?: unknown } | null) : null;
  return typeof body?.data === 'object' && body.data !== null ? (body.data as Record<string, unknown>) : {};
};

const keyOf = (reason: string | null | undefined): MessageKey | null => {
  const key = `fiscal_rc_no_${reason ?? ''}`;
  return isMessageKey(key) ? key : null;
};

export function reasonText(reason: string | null | undefined, message: string | null | undefined, t: Translate, language: Language, data: Record<string, unknown> = {}): string {
  const key = keyOf(reason);
  if (!key) return message || t('unknownError');
  const text = t(key, {
    expected: typeof data.expected === 'string' ? formatMoney(data.expected, language) : '',
    receipt: typeof data.receipt_uuid === 'string' ? data.receipt_uuid.slice(0, 8).toUpperCase() : '—',
  });
  return message && WITH_DETAIL.includes(reason ?? '') ? `${text} ${message}` : text;
}

// A sending that says `sale_changed` compared the sums of the bill and of the receipt; in a preview it is about the lines
export function resendRefusalText(error: unknown, t: Translate, language: Language): string {
  return reasonOf(error) === 'sale_changed' ? t('fiscal_rc_saleChangedNotSent') : refusalText(error, t, language);
}

export function refusalText(error: unknown, t: Translate, language: Language): string {
  const reason = reasonOf(error);
  if (keyOf(reason)) return reasonText(reason, isStaffApiError(error) && error.hasServerMessage ? error.message : null, t, language, dataOf(error));
  if (getApiErrorStatus(error) === 404) return t('fiscal_rc_no_not_found');
  return errorText(error, t);
}
