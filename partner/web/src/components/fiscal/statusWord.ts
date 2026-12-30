import { isMessageKey, type Translate } from '@/i18n';

// The state of a fiscal receipt in words, for the pages that show it beside a payment (vouchers, banquets, bookings). A code this
// panel does not know yet gets a neutral word: a person never reads the code itself.
export function fiscalStatusWord(t: Translate, status: string | null | undefined): string {
  if (!status) return '—';
  const key = `fiscal_rc_st_${status}`;
  return isMessageKey(key) ? t(key) : t('fiscal_rc_statusUnknown');
}
