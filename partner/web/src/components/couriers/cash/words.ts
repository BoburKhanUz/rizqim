import { dispatchErrorText, isStaffApiError, issueDecisionText, issueReasonText, type CourierIssue, type CourierIssueDecision } from '@rizqim/staff';
import type { Language } from '@rizqim/ui';
import type { MessageKey, Translate } from '@/i18n';
import { cashMoney, signOf } from './money';

// What the panel says about the couriers' money. The server's lists grow (reasons, decisions, kinds of entries): whatever is not
// known here has its general words and never breaks the page.

// A balance: above zero the courier owes the store, below zero the store owes the courier
export function balanceText(balance: string | number, t: Translate, language: Language): string {
  const sign = signOf(balance);
  if (sign === 0) return t('cour_cash_even');
  return t(sign > 0 ? 'cour_cash_owes' : 'cour_cash_owed', { amount: cashMoney(String(balance).replace('-', ''), language) });
}

// 0 has a meaning of its own: the courier pays before the food leaves
export const limitText = (limit: string, t: Translate, language: Language): string => (signOf(limit) === 0 ? t('cour_cash_limitZero') : t('cour_cash_limitUpTo', { amount: cashMoney(limit, language) }));

const ENTRIES: Record<string, MessageKey> = {
  collected: 'cour_cash_entry_collected',
  handover: 'cour_cash_entry_handover',
  payout: 'cour_cash_entry_payout',
  fee_kept: 'cour_cash_entry_fee_kept',
  goods_lost: 'cour_cash_entry_goods_lost',
  shortage: 'cour_cash_entry_shortage',
  non_cash: 'cour_cash_entry_non_cash',
  adjustment: 'cour_cash_entry_adjustment',
};
const own = <T>(map: Record<string, T>, key: string): T | undefined => (Object.hasOwn(map, key) ? map[key] : undefined);

export const entryText = (type: string, t: Translate): string => t(own(ENTRIES, type) ?? 'cour_cash_entry_other');

// --- Issues ---------------------------------------------------------------------------------------------------------

// @rizqim/staff looks its words up without a fallback and throws on a reason or a decision newer than itself (row K2-W1 gives it one)
function wordsOr<T>(read: () => T, otherwise: T): T {
  try {
    return read();
  } catch {
    return otherwise;
  }
}

export const reasonWords = (reason: CourierIssue['reason'], t: Translate, language: Language) =>
  wordsOr(() => issueReasonText(reason, language), { title: t('cour_iss_otherTitle'), text: t('cour_iss_otherText') });

// null: this page does not know what the decision does
export const decisionWords = (decision: CourierIssueDecision, language: Language) => wordsOr(() => issueDecisionText(decision, language), null);

const CASH_REASONS: readonly string[] = ['over_limit', 'cash_unsettled', 'lost_then_delivered'];

// The decisions a person can take on an issue. These reasons exist only where the couriers' cash is kept, and there a decision
// about cash is refused without courier_cash.manage.
export function decisionsFor(issue: CourierIssue, manageCash: boolean): { decisions: CourierIssueDecision[]; unknown: boolean; notTheirs: boolean } {
  const known = issue.decisions.filter((decision) => decisionWords(decision, 'uz') !== null);
  const decisions = manageCash || !CASH_REASONS.includes(issue.reason) ? known : known.filter((decision) => !decision.startsWith('cash_'));
  return { decisions, unknown: known.length < issue.decisions.length, notTheirs: decisions.length < known.length };
}

// --- Refusals -------------------------------------------------------------------------------------------------------

type Refusal = Record<string, unknown>;
const refusalOf = (error: unknown): Refusal => (isStaffApiError(error) ? ((error.body as { data?: Refusal } | null)?.data ?? {}) : {});
const amountIn = (data: Refusal, name: string): string | null => (typeof data[name] === 'string' ? data[name] : null);

// What a courier has to pay in before the food leaves, from the refusal 409 `cash_limit`; null: refused for another reason
export function cashLimitOf(error: unknown): { due: string | null; assignFirst: boolean } | null {
  if (!isStaffApiError(error) || error.reason !== 'cash_limit') return null;
  const data = refusalOf(error);
  return { due: amountIn(data, 'due'), assignFirst: data.assign_first === true };
}

const dueText = (due: string | null, t: Translate, language: Language): string => (due === null ? t('cour_cash_err_limitNoSum') : t('cour_cash_err_limit', { amount: cashMoney(due, language) }));
export const limitHandOverText = ({ due }: { due: string | null }, t: Translate, language: Language): string => `${dueText(due, t, language)} ${t('cour_cash_err_limitHandOver')}`;

const PLAIN: Record<string, MessageKey> = {
  busy: 'cour_cash_err_busy',
  nothing_to_hand_over: 'cour_cash_err_nothing',
  self_receive: 'cour_cash_err_self',
  not_collected: 'cour_cash_err_notCollected',
  already_reversed: 'cour_cash_err_alreadyReversed',
  already_charged: 'cour_cash_err_alreadyCharged',
  not_implemented: 'cour_cash_err_notYet',
};
const TOO_MUCH: Record<string, MessageKey> = { exceeds_due: 'cour_cash_err_exceedsDue', exceeds_credit: 'cour_cash_err_exceedsCredit', exceeds_balance: 'cour_cash_err_exceedsBalance' };

// A refusal that is about a courier's money, in the person's language; null for any other
export function cashRefusalText(error: unknown, t: Translate, language: Language): string | null {
  if (!isStaffApiError(error) || error.reason === undefined) return null;
  const data = refusalOf(error);
  const limit = cashLimitOf(error);
  if (limit) {
    return `${dueText(limit.due, t, language)} ${t(limit.assignFirst ? 'cour_cash_err_limitAssign' : 'cour_cash_err_limitNext')}`;
  }
  if (error.reason === 'cash_in_hand') {
    const balance = amountIn(data, 'balance');
    return balance === null ? t('cour_cash_err_inHandNoSum') : t('cour_cash_err_inHand', { amount: cashMoney(balance, language) });
  }
  if (error.reason === 'courier_has_cash') return hasCashText(data, t, language);
  const tooMuch = own(TOO_MUCH, error.reason);
  if (tooMuch) {
    const max = amountIn(data, 'max');
    return max === null ? t('cour_cash_err_exceeds') : t(tooMuch, { amount: cashMoney(max, language) });
  }
  const plain = own(PLAIN, error.reason);
  return plain ? t(plain) : null;
}

// 409 `courier_has_cash`: an employee with money open stays until it is settled; food in hand (`held`) is sorted out first
function hasCashText(data: Refusal, t: Translate, language: Language): string {
  const [balance, held] = [amountIn(data, 'balance') ?? '0', amountIn(data, 'held') ?? '0'];
  const open = [...(signOf(balance) === 0 ? [] : [`${balanceText(balance, t, language)}.`]), ...(signOf(held) === 0 ? [] : [`${t('cour_cash_held', { amount: cashMoney(held, language) })}.`])];
  return [t('cour_cash_err_hasCash'), ...open, t(signOf(held) === 0 ? 'cour_cash_err_hasCashNext' : 'cour_cash_err_hasFoodNext')].join(' ');
}

// A failed request of the couriers page: about money, or anything else of /dispatch
export const courierErrorText = (error: unknown, t: Translate, language: Language): string => cashRefusalText(error, t, language) ?? dispatchErrorText(error, language);

// A failed request about a courier's account: there `not_found` is the account
export const cashErrorText = (error: unknown, t: Translate, language: Language): string =>
  isStaffApiError(error) && error.reason === 'not_found' ? t('cour_cash_err_notFound') : courierErrorText(error, t, language);
