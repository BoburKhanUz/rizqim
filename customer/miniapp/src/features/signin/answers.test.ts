import { describe, expect, it } from 'vitest';
import { readFailure, readSentCode, readSignIn, type ServerAnswer } from './answers';
import { codeInClip, codeInside, codeTyped, failureText } from './words';

// The frozen answers of the server: packages/api-spec/fixtures/customer
const fixtures = import.meta.glob<{ success?: boolean; message?: string; data?: unknown }>('../../../../../packages/api-spec/fixtures/customer/*.json', { eager: true, import: 'default' });

function fixtureAnswer(name: string): ServerAnswer {
  const body = Object.entries(fixtures).find(([path]) => path.endsWith(`/${name}.json`))?.[1];
  if (!body) throw new Error(`no fixture ${name}`);
  const data = body.data && !Array.isArray(body.data) ? (body.data as Record<string, unknown>) : null;
  return { status: Number(/\.(\d{3})\./.exec(`${name}.`)?.[1]), data, message: body.message ?? '', retryAfter: null };
}

describe('the answers of the sign-in, from the frozen fixtures', () => {
  it.each(['verify.200.known', 'verify.200.new', 'claim.200.mine', 'claim.200.not_mine', 'decline.200'])('%s signs in', (name) => {
    expect(readSignIn(fixtureAnswer(name)).kind).toBe('signedIn');
  });

  it('asks for the Telegram approval with the number', () => {
    expect(readSignIn(fixtureAnswer('verify.202.approval_required'))).toEqual({ kind: 'approval', token: '<approval-token>', matchCode: '47', expiresIn: 600 });
  });

  it.each(['verify.202.existing_account', 'approval.200.approved'])('%s asks whose account it is, with the month only', (name) => {
    expect(readSignIn(fixtureAnswer(name))).toEqual({ kind: 'claim', token: '<claim-token>', openedMonth: '2026-03', expiresIn: 600 });
  });

  it('waits while Telegram has not answered', () => {
    expect(readSignIn(fixtureAnswer('approval.200.pending'))).toEqual({ kind: 'pending' });
  });

  it('offers the accounts by the month they were opened', () => {
    expect(readSignIn(fixtureAnswer('verify.409.account_selection_required'))).toEqual({
      kind: 'choose',
      token: '<selection-token>',
      accounts: [
        { ref: 'Zm9vYmFyYmF6cXV4MTIzNA', openedMonth: '2025-11' },
        { ref: 'cXV4YmF6YmFyZm9vNDMyMQ', openedMonth: '2026-03' },
      ],
    });
  });

  it.each([
    ['verify.403.customer_app_off', 'customer_app_off'],
    ['verify.403.platform_account', 'platform_account'],
  ])('%s closes the sign-in', (name, reason) => {
    expect(readSignIn(fixtureAnswer(name))).toEqual({ kind: 'closed', reason });
  });

  it.each([
    ['verify.422.code', { code: 'codeWrong' }],
    ['verify.422.device_required', { code: 'deviceRequired' }],
    ['approval.410.denied', { code: 'approvalDenied' }],
    ['approval.410.expired', { code: 'approvalExpired' }],
    ['claim.410.expired', { code: 'claimExpired' }],
    ['claim.429.new_account_limit', { code: 'newAccountLimit', days: 28 }],
    ['select-account.422.selection_invalid', { code: 'selectionInvalid' }],
  ])('%s is a failure with a way on', (name, failure) => {
    expect(readSignIn(fixtureAnswer(name), 'code')).toEqual({ kind: 'failed', failure });
  });
});

describe('refusals of the screens before the app', () => {
  it.each([
    ['deletion.403.account_deletion_off', { code: 'deletionOff' }],
    ['write.409.deletion_pending', { code: 'deletionPending' }],
    ['phone-verify-code.403.use_phone_change', { code: 'usePhoneChange' }],
    ['phone-change.409.review_account', { code: 'reviewAccount' }],
  ])('%s', (name, failure) => {
    expect(readFailure(fixtureAnswer(name))).toEqual(failure);
  });
});

describe('what the fixtures do not say', () => {
  const answer = (status: number, extra: Partial<ServerAnswer> = {}): ServerAnswer => ({ status, data: null, message: '', retryAfter: null, ...extra });

  it('tells no connection from a refusal, and a limit says how long', () => {
    expect(readFailure(answer(0))).toEqual({ code: 'offline' });
    expect(readFailure(answer(-1))).toEqual({ code: 'unavailable' });
    expect(readFailure(answer(429, { retryAfter: 1200 }))).toEqual({ code: 'tooMany', waitSeconds: 1200 });
    expect(readFailure(answer(429))).toEqual({ code: 'tooMany', waitSeconds: 60 });
    const said = (waitSeconds: number) => failureText((key, params) => `${key} ${params?.count ?? ''}`, { code: 'tooMany', waitSeconds });
    expect([said(45), said(60), said(3600), said(72_000)]).toEqual(['errorTooManySeconds 45', 'errorTooManyMinutes 1', 'errorTooManyMinutes 60', 'errorTooManyHours 20']);
    expect(readFailure(answer(500), 'send')).toEqual({ code: 'smsFailed' });
    expect(readFailure(answer(422), 'send')).toEqual({ code: 'phoneInvalid' });
  });

  it('a limit without the days still has its own text', () => {
    expect(readFailure(answer(429, { data: { reason: 'new_account_limit' } }))).toEqual({ code: 'newAccountLimit' });
  });

  it('never takes a success it does not understand for a sign-in', () => {
    expect(readSignIn(answer(200, { data: {} }))).toEqual({ kind: 'failed', failure: { code: 'server' } });
    expect(readSignIn(answer(200, { data: { token: 'x' } }))).toEqual({ kind: 'failed', failure: { code: 'server' } });
    expect(readSignIn(answer(202, { data: { reason: 'approval_required', approval_token: 'x' } }))).toEqual({ kind: 'failed', failure: { code: 'server' } });
  });

  it('a month that is not one is left out rather than shown', () => {
    expect(readSignIn(answer(202, { data: { reason: 'existing_account', claim_token: 'c', opened_month: 'Aziz' } }))).toMatchObject({ kind: 'claim', openedMonth: '' });
  });
});

describe('where the code went', () => {
  const sent = (data: Record<string, unknown> | null) => readSentCode({ status: 200, data, message: '', retryAfter: null });

  it('is an SMS unless the server says "telegram": an older one says nothing', () => {
    expect(readSentCode(fixtureAnswer('send-code.200'))).toEqual({ channel: 'sms' });
    expect(sent(null)).toEqual({ channel: 'sms' });
    expect(readSentCode(fixtureAnswer('send-code.200.sms'))).toEqual({ channel: 'sms' });
    expect(readSentCode(fixtureAnswer('send-code.200.telegram'))).toEqual({ channel: 'telegram', botUrl: 'https://t.me/rizqim_bot' });
    expect(sent({ code: null, channel: 'telegram', bot_url: null })).toEqual({ channel: 'telegram', botUrl: null });
    expect(sent({ code: null, channel: 'telegram', bot_url: 'javascript:alert(1)' })).toEqual({ channel: 'telegram', botUrl: null });
  });
});

describe('the code in what was typed or copied', () => {
  it.each([
    ['482193', '482193'],
    [' 482 193 ', '482193'],
    ['482-193', '482193'],
    ['Rizqim kodi: 482193. 5 daqiqa.', '482193'],
    ['+998901234567', null],
    ['48219', null],
    ['', null],
  ])('%j holds %j', (text, code) => expect(codeInside(text)).toBe(code));

  it.each([
    ['482193', '482193'],
    [' 482193\n', '482193'],
    ["RIZQIM kirish kodi: 482193\n\nHech kimga aytmang, RIZQIM xodimiga ham. Kod 5 daqiqa amal qiladi.\n\nSo'ramagan bo'lsangiz, e'tibor bermang.", '482193'],
    ['Bank: 482193 kodini hech kimga aytmang', null],
    ['482193 dona', null],
    ['4821930', null],
    ['+998901234567', null],
    ['RIZQIM', null],
    ['', null],
  ])('copied elsewhere, %j holds %j', (text, code) => expect(codeInClip(text)).toBe(code));

  it('a whole new code takes the place of the digits before it; more than six are not kept', () => {
    expect(codeTyped('48x2')).toBe('482');
    expect(codeTyped('48482193', '48')).toBe('482193');
    expect(codeTyped('4821937', '482193')).toBe('482193');
  });
});
