// What the server's answers mean for the sign-in (docs/PHASE9_PLAN.md 6.1; packages/api-spec/fixtures/customer). Pure: the
// screens never look at a status or a `reason`, only at what comes out of here. The server's own `message` is Uzbek only
// and is never shown: every refusal has its text in three languages, with what to do next (src/i18n/extra/signin.ts).

import type { SentCodeData } from './codeChannel';

/** An answer as the platform hands it over. status 0: no connection; below 0: this page cannot sign anyone in at all. */
export interface ServerAnswer {
  status: number;
  data: Record<string, unknown> | null;
  message: string;
  retryAfter: number | null;
}

/** Where the code that was asked for went. */
export type SentCode = { channel: 'sms' } | { channel: 'telegram'; botUrl: string | null };

export type FailureCode =
  | 'offline'
  | 'server'
  | 'tooMany'
  | 'phoneInvalid'
  | 'smsFailed'
  | 'codeWrong'
  | 'codeExpired'
  | 'approvalDenied'
  | 'approvalExpired'
  | 'claimExpired'
  | 'selectionInvalid'
  | 'newAccountLimit'
  | 'deviceRequired'
  | 'reviewAccount'
  | 'phoneElsewhere'
  | 'usePhoneChange'
  | 'deletionPending'
  | 'deletionOff'
  | 'nameInvalid'
  | 'unavailable';

export interface Failure {
  code: FailureCode;
  /** tooMany: how long the server asks to wait. */
  waitSeconds?: number;
  /** newAccountLimit: in how many days it works again, when the server said. */
  days?: number;
}

/** Why nobody can sign in here with this phone or at all: a screen of its own, not a line under a field. */
export type ClosedReason = 'customer_app_off' | 'platform_account' | 'account_blocked';

export interface Account {
  ref: string;
  /** "2026-03" */
  openedMonth: string;
}

export type SignInResult =
  | { kind: 'signedIn'; data: Record<string, unknown> }
  | { kind: 'approval'; token: string; matchCode: string; expiresIn: number }
  | { kind: 'claim'; token: string; openedMonth: string; expiresIn: number }
  | { kind: 'choose'; token: string; accounts: Account[] }
  | { kind: 'pending' }
  | { kind: 'closed'; reason: ClosedReason }
  | { kind: 'failed'; failure: Failure };

const text = (value: unknown): string => (typeof value === 'string' ? value : '');
const seconds = (value: unknown, fallback: number): number => (typeof value === 'number' && value > 0 ? value : fallback);
const month = (value: unknown): string => (/^\d{4}-(0[1-9]|1[0-2])$/.test(text(value)) ? text(value) : '');

const BY_REASON: Record<string, FailureCode> = {
  approval_denied: 'approvalDenied',
  approval_expired: 'approvalExpired',
  claim_expired: 'claimExpired',
  selection_invalid: 'selectionInvalid',
  device_required: 'deviceRequired',
  review_account: 'reviewAccount',
  phone_linked_to_another_account: 'phoneElsewhere',
  use_phone_change: 'usePhoneChange',
  deletion_pending: 'deletionPending',
  account_deletion_off: 'deletionOff',
  sms_failed: 'smsFailed',
  code_invalid: 'codeWrong',
  code_expired: 'codeExpired',
};

const CLOSED: readonly string[] = ['customer_app_off', 'platform_account', 'account_blocked'] satisfies ClosedReason[];

/** `what`: the call that was refused, for the refusals that carry no `reason`. */
export function readFailure(answer: ServerAnswer, what: 'send' | 'code' | 'name' | 'step' = 'step'): Failure {
  if (answer.status < 0) return { code: 'unavailable' };
  if (answer.status === 0) return { code: 'offline' };
  const reason = text(answer.data?.reason);
  if (reason === 'new_account_limit') {
    const days = answer.data?.retry_after_days;
    return typeof days === 'number' && days > 0 ? { code: 'newAccountLimit', days: Math.ceil(days) } : { code: 'newAccountLimit' };
  }
  if (BY_REASON[reason]) return { code: BY_REASON[reason] };
  if (answer.status === 429) return { code: 'tooMany', waitSeconds: seconds(answer.retryAfter, 60) };
  if (answer.status === 422 && what === 'code') return { code: 'codeWrong' };
  if (answer.status === 422 && what === 'send') return { code: 'phoneInvalid' };
  if (answer.status === 422 && what === 'name') return { code: 'nameInvalid' };
  if (answer.status >= 500 && what === 'send') return { code: 'smsFailed' };
  return { code: 'server' };
}

/** A 200 of send-code. Anything but a clear "telegram" is an SMS: that is what a server without the bot's codes has sent. */
export function readSentCode(answer: ServerAnswer): SentCode {
  const data = (answer.data ?? {}) as Partial<SentCodeData>;
  if (data.channel !== 'telegram') return { channel: 'sms' };
  return { channel: 'telegram', botUrl: /^https:\/\//.test(text(data.bot_url)) ? text(data.bot_url) : null };
}

const failed = (failure: Failure): SignInResult => ({ kind: 'failed', failure });

/** The answer of verify, select-account, approval, decline and claim. */
export function readSignIn(answer: ServerAnswer, what: 'code' | 'step' = 'step'): SignInResult {
  const data = answer.data ?? {};
  const reason = text(data.reason);
  if (answer.status === 200 && text(data.token) !== '' && typeof data.user === 'object' && data.user !== null) return { kind: 'signedIn', data };
  if (answer.status === 200 && data.state === 'pending') return { kind: 'pending' };

  const claimed = text(data.claim_token);
  if (((answer.status === 200 && data.state === 'approved') || (answer.status === 202 && reason === 'existing_account')) && claimed !== '') {
    return { kind: 'claim', token: claimed, openedMonth: month(data.opened_month), expiresIn: seconds(data.expires_in, 600) };
  }
  if (answer.status === 202 && reason === 'approval_required' && text(data.approval_token) !== '' && /^\d{2}$/.test(String(data.match_code))) {
    return { kind: 'approval', token: text(data.approval_token), matchCode: String(data.match_code), expiresIn: seconds(data.expires_in, 600) };
  }
  if (answer.status === 409 && reason === 'account_selection_required' && Array.isArray(data.accounts)) {
    const accounts = data.accounts
      .map((entry: unknown) => (typeof entry === 'object' && entry !== null ? (entry as Record<string, unknown>) : {}))
      .map((entry) => ({ ref: text(entry.ref), openedMonth: month(entry.opened_month) }))
      .filter((entry) => entry.ref !== '');
    if (accounts.length > 0 && text(data.selection_token) !== '') return { kind: 'choose', token: text(data.selection_token), accounts };
  }
  if (CLOSED.includes(reason)) return { kind: 'closed', reason: reason as ClosedReason };
  // A 2xx nobody understands is a server newer or broken, never a sign-in
  return failed(answer.status >= 200 && answer.status < 300 ? { code: 'server' } : readFailure(answer, what));
}
