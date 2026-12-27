import { describe, expect, it } from 'vitest';
import { readFailure, readSignIn, type ServerAnswer } from './answers';
import { failureText } from './words';
import { signinTexts, type SigninText } from '../../i18n/extra/signin';
import type { Language } from '../../store/languageStore';
import expired from '../../../../../packages/api-spec/fixtures/customer/verify.422.code_expired.json';
import limit from '../../../../../packages/api-spec/fixtures/customer/claim.429.new_account_limit.json';

const answer = (status: number, body: { message?: string; data: object }): ServerAnswer => ({
  status,
  data: body.data as Record<string, unknown>,
  message: body.message ?? '',
  retryAfter: null,
});

const said = (language: Language, failure: Parameters<typeof failureText>[1]): string =>
  failureText((key: SigninText, values?: Record<string, string | number>) => signinTexts.get(key, values, language), failure);

describe('a code that ran out is not a wrong code', () => {
  it('has its own failure', () => {
    expect(readSignIn(answer(422, expired), 'code')).toEqual({ kind: 'failed', failure: { code: 'codeExpired' } });
    expect(readFailure(answer(422, { data: { reason: 'code_invalid' } }), 'code')).toEqual({ code: 'codeWrong' });
  });

  it.each(['uz', 'ru', 'en'] as const)('has its own text (%s)', (language) => {
    const text = said(language, { code: 'codeExpired' });
    expect(text.length).toBeGreaterThan(10);
    expect(text).not.toBe(said(language, { code: 'codeWrong' }));
  });
});

describe('the wait for a new account', () => {
  it('comes from the field, whatever the sentence says', () => {
    expect(readFailure(answer(429, { message: 'No number here', data: limit.data }))).toEqual({ code: 'newAccountLimit', days: 28 });
    expect(readFailure(answer(429, { message: '5 kundan keyin', data: { reason: 'new_account_limit', retry_after_days: 12 } }))).toEqual({ code: 'newAccountLimit', days: 12 });
  });

  it.each([0, -3, '7', null])('a field that is no number of days (%s) shows no days', (retry_after_days) => {
    expect(readFailure(answer(429, { data: { reason: 'new_account_limit', retry_after_days } }))).toEqual({ code: 'newAccountLimit' });
  });

  it.each(['uz', 'ru', 'en'] as const)('the days are said (%s)', (language) => {
    expect(said(language, { code: 'newAccountLimit', days: 28 })).toContain('28');
  });
});
