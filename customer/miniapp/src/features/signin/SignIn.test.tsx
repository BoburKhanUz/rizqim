import { act, cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { useLanguageStore } from '../../store/languageStore';
import type { ServerAnswer } from './answers';
import type { PendingCode } from './pendingCode';
import type { SignInPort } from './port';
import { SignIn } from './SignIn';

const fixtures = import.meta.glob<{ message?: string; data?: unknown }>('../../../../../packages/api-spec/fixtures/customer/*.json', { eager: true, import: 'default' });
function fixture(name: string): ServerAnswer {
  const body = Object.entries(fixtures).find(([path]) => path.endsWith(`/${name}.json`))?.[1];
  if (!body) throw new Error(`no fixture ${name}`);
  return { status: Number(/\.(\d{3})\./.exec(`${name}.`)?.[1]), data: Array.isArray(body.data) ? null : (body.data as Record<string, unknown>), message: body.message ?? '', retryAfter: null };
}

function fakePort(overrides: Partial<SignInPort> = {}): SignInPort {
  const once = (name: string) => vi.fn(() => Promise.resolve(fixture(name)));
  return {
    ready: vi.fn(() => Promise.resolve('open' as const)),
    sendCode: once('send-code.200'),
    verify: once('verify.200.known'),
    selectAccount: once('verify.200.known'),
    approval: once('approval.200.pending'),
    decline: once('decline.200'),
    claim: once('claim.200.mine'),
    enter: vi.fn(() => Promise.resolve(true)),
    listenForCode: () => () => {},
    onReturn: () => () => {},
    supportUrl: () => 'https://t.me/rizqim_bot',
    openUrl: vi.fn(),
    listenForCopiedCode: () => () => {},
    pendingCode: () => null,
    keepPendingCode: vi.fn(),
    ...overrides,
  };
}

const button = (name: string | RegExp) => screen.getByRole('button', { name });

async function toCode(port: SignInPort) {
  render(<SignIn port={port} farewell={null} />);
  fireEvent.change(screen.getByLabelText('Your phone number'), { target: { value: '90 123 45 67' } });
  fireEvent.click(button('Get a code'));
  await screen.findByRole('heading', { name: 'Enter the code' });
}

/** Comes back from Telegram. The screen is drawn before its effects run: a return before anyone listens would be lost. */
function comeBack() {
  let listener: (() => void) | null = null;
  return {
    onReturn: (heard: () => void) => ((listener = heard), () => (listener = null)),
    now: async () => {
      await waitFor(() => expect(listener).not.toBeNull());
      act(() => listener?.());
    },
  };
}

async function enterCode(port: SignInPort) {
  await toCode(port);
  fireEvent.change(screen.getByLabelText('SMS code'), { target: { value: '123456' } });
}

beforeEach(() => useLanguageStore.setState({ language: 'en' }));
afterEach(() => {
  cleanup();
  vi.useRealTimers();
});

describe('phone and code', () => {
  it('sends the number, then the code as soon as it is whole, and signs in once', async () => {
    const port = fakePort();
    await enterCode(port);
    await waitFor(() => expect(port.enter).toHaveBeenCalledTimes(1));
    expect(port.sendCode).toHaveBeenCalledWith('+998901234567', 'auto');
    expect(port.verify).toHaveBeenCalledTimes(1);
    expect(port.verify).toHaveBeenCalledWith({ phone: '+998901234567', code: '123456' });
  });

  it('takes a number pasted with the country code', () => {
    render(<SignIn port={fakePort()} farewell={null} />);
    const field = screen.getByLabelText('Your phone number');
    fireEvent.change(field, { target: { value: '+998 90 123-45-67' } });
    expect(field).toHaveValue('90 123 45 67');
  });

  it('asks nothing of the server before the first number', () => {
    const port = fakePort();
    render(<SignIn port={port} farewell={null} />);
    expect(port.ready).not.toHaveBeenCalled();
  });

  it('fills the code the platform read from the SMS', async () => {
    const listenForCode = vi.fn<(onCode: (code: string) => void) => () => void>(() => () => {});
    const port = fakePort({ listenForCode });
    await toCode(port);
    await waitFor(() => expect(listenForCode).toHaveBeenCalled()); // the field is drawn a moment before the listening begins
    act(() => listenForCode.mock.calls[0]![0]('654321'));
    await waitFor(() => expect(port.verify).toHaveBeenCalledWith({ phone: '+998901234567', code: '654321' }));
  });

  it('a wrong code says what to do, keeps the screen and does not send itself again', async () => {
    const port = fakePort({ verify: vi.fn(() => Promise.resolve(fixture('verify.422.code'))) });
    await enterCode(port);
    expect(await screen.findByRole('alert')).toHaveTextContent('The code is wrong or too old. Check it or get a new one.');
    expect(screen.getByLabelText('SMS code')).toHaveAttribute('aria-invalid', 'true');
    expect(port.verify).toHaveBeenCalledTimes(1);
  });

  it('a new code can be asked for after a minute, not before', async () => {
    const port = fakePort();
    await toCode(port);
    expect(screen.queryByRole('button', { name: 'Send the code again' })).toBeNull();
    vi.useFakeTimers({ now: Date.now() + 61_000, toFake: ['Date'] });
    fireEvent.click(await screen.findByRole('button', { name: 'Send the code again' }, { timeout: 3000 }));
    await waitFor(() => expect(port.sendCode).toHaveBeenCalledTimes(2));
  });

  it.each([
    [{ status: 429, retryAfter: 1200 }, 'Too many tries. Try again in 20 min.'],
    [{ status: 429, retryAfter: 30 }, 'Too many tries. Try again in 30 s.'],
    [{ status: 0 }, 'No internet. Check your connection and try again.'],
    [{ status: 503 }, 'We could not send the text. Try again a little later.'],
    [{ status: -1 }, 'You cannot sign in here. Install the Rizqim app from Google Play.'],
  ])('a number refused with %o stays on the first screen with a way on', async (answer, text) => {
    render(<SignIn port={fakePort({ sendCode: () => Promise.resolve({ data: null, message: 'uz', retryAfter: null, ...answer }) })} farewell={null} />);
    fireEvent.change(screen.getByLabelText('Your phone number'), { target: { value: '901234567' } });
    fireEvent.click(button('Get a code'));
    expect(await screen.findByRole('alert')).toHaveTextContent(text);
  });
});

// What the server adds once it can send the code through its bot
const sentTo = (channel: 'telegram' | 'sms', botUrl?: string | null): ServerAnswer => {
  const sent = fixture(`send-code.200.${channel}`);
  return botUrl === undefined ? sent : { ...sent, data: { ...sent.data, bot_url: botUrl } };
};
const refusal = (answer: Partial<ServerAnswer>): ServerAnswer => ({ status: 500, data: null, message: 'uz', retryAfter: null, ...answer });

describe('the code from the Telegram bot', () => {
  const byBot = (overrides: Partial<SignInPort> = {}) => fakePort({ sendCode: vi.fn((_phone, channel) => Promise.resolve(sentTo(channel === 'auto' ? 'telegram' : 'sms'))), ...overrides });
  const field = () => screen.getByLabelText('Code from Telegram');

  async function toBot(port: SignInPort) {
    render(<SignIn port={port} farewell={null} />);
    fireEvent.change(screen.getByLabelText('Your phone number'), { target: { value: '901234567' } });
    fireEvent.click(button('Get a code'));
    await screen.findByRole('heading', { name: 'Enter the code from Telegram' });
  }

  it('is sent as one, and the phone is not told to look for an SMS', async () => {
    const listenForCode = vi.fn(() => () => {});
    const port = byBot({ listenForCode });
    await toBot(port);
    expect(field()).toHaveAttribute('autocomplete', 'off');
    fireEvent.change(field(), { target: { value: '482193' } });
    await waitFor(() => expect(port.enter).toHaveBeenCalledTimes(1));
    expect(port.verify).toHaveBeenCalledWith({ phone: '+998901234567', code: '482193', channel: 'telegram' });
    expect(listenForCode).not.toHaveBeenCalled();
  });

  it('is pasted in one go, out of the whole message too, over what was typed', async () => {
    const port = byBot();
    await toBot(port);
    fireEvent.change(field(), { target: { value: '48' } });
    fireEvent.paste(field(), { clipboardData: { getData: () => 'Rizqim: kirish kodi 482 193. 5 daqiqa amal qiladi' } });
    await waitFor(() => expect(port.verify).toHaveBeenCalledWith({ phone: '+998901234567', code: '482193', channel: 'telegram' }));
    expect(port.verify).toHaveBeenCalledTimes(1);
  });

  it('opens the bot, and the digits typed so far are there on the way back', async () => {
    const back = comeBack();
    const port = byBot({ onReturn: back.onReturn });
    await toBot(port);
    fireEvent.change(field(), { target: { value: '482' } });
    fireEvent.click(button('Open Telegram'));
    expect(port.openUrl).toHaveBeenCalledWith('https://t.me/rizqim_bot');
    act(() => {
      document.dispatchEvent(new Event('visibilitychange'));
    });
    expect(field()).toHaveValue('482');
    expect(port.sendCode).toHaveBeenCalledTimes(1);
  });

  it.each([[null], ['tg://resolve?domain=x']])('has no "Open Telegram" when the address is %s', async (botUrl) => {
    await toBot(byBot({ sendCode: () => Promise.resolve(sentTo('telegram', botUrl)) }));
    expect(screen.queryByRole('button', { name: 'Open Telegram' })).toBeNull();
    expect(button('Get the code by SMS')).toBeEnabled();
  });

  it('"by SMS" asks at once; the SMS code says nothing of Telegram, and "again" asks for an SMS again', async () => {
    const port = byBot({ verify: vi.fn(() => Promise.resolve(fixture('verify.422.code'))) });
    await toBot(port);
    fireEvent.change(field(), { target: { value: '48' } });
    fireEvent.click(button('Get the code by SMS'));
    await screen.findByRole('heading', { name: 'Enter the code' });
    expect(port.sendCode).toHaveBeenLastCalledWith('+998901234567', 'sms');
    const sms = screen.getByLabelText('SMS code');
    expect(sms).toHaveValue('');
    expect(sms).toHaveAttribute('autocomplete', 'one-time-code');
    fireEvent.change(sms, { target: { value: '654321' } });
    expect(await screen.findByRole('alert')).toHaveTextContent('Check it or get a new one.');
    expect(port.verify).toHaveBeenCalledWith({ phone: '+998901234567', code: '654321' });
    vi.useFakeTimers({ now: Date.now() + 61_000, toFake: ['Date'] });
    fireEvent.click(await screen.findByRole('button', { name: 'Send the code again' }, { timeout: 3000 }));
    await waitFor(() => expect(port.sendCode).toHaveBeenCalledTimes(3));
    expect(port.sendCode).toHaveBeenLastCalledWith('+998901234567', 'sms');
  });

  it('"again" after an SMS nobody asked for asks as the first time: it may be the bot now', async () => {
    const sendCode = vi.fn<SignInPort['sendCode']>().mockResolvedValueOnce(sentTo('sms')).mockResolvedValue(sentTo('telegram'));
    await toCode(fakePort({ sendCode }));
    vi.useFakeTimers({ now: Date.now() + 61_000, toFake: ['Date'] });
    fireEvent.click(await screen.findByRole('button', { name: 'Send the code again' }, { timeout: 3000 }));
    await screen.findByRole('heading', { name: 'Enter the code from Telegram' });
    expect(sendCode).toHaveBeenLastCalledWith('+998901234567', 'auto');
  });

  it.each([
    ['wrong', () => fixture('verify.422.code'), 'The code is wrong or too old. Enter the last code from the bot or get one by SMS.'],
    ['expired', () => fixture('verify.422.code_expired'), 'This code has run out. Get one by SMS.'],
    ['too many', () => refusal({ status: 429, retryAfter: 600 }), 'Too many tries. Try again in 10 min.'],
    ['offline', () => refusal({ status: 0 }), 'No internet. Check your connection and try again.'],
  ])('a code refused (%s) says what to do, and the way by SMS stays', async (_name, answer, text) => {
    await toBot(byBot({ verify: () => Promise.resolve(answer()) }));
    fireEvent.change(field(), { target: { value: '111222' } });
    expect(await screen.findByRole('alert')).toHaveTextContent(text);
    expect(field()).toHaveValue('111222');
    expect(button('Get the code by SMS')).toBeEnabled();
  });

  it.each([
    [{ status: 429, retryAfter: 40 }, 'Too many tries. Try again in 40 s.'],
    [{ status: 0 }, 'No internet. Check your connection and try again.'],
    [{ status: 503 }, 'We could not send the text. Try again a little later.'],
  ])('an SMS refused with %o keeps the bot\'s screen and what was typed', async (answer, text) => {
    await toBot(byBot({ sendCode: (_phone, channel) => Promise.resolve(channel === 'auto' ? sentTo('telegram') : refusal(answer)) }));
    fireEvent.change(field(), { target: { value: '48' } });
    fireEvent.click(button('Get the code by SMS'));
    expect(await screen.findByRole('alert')).toHaveTextContent(text);
    expect(field()).toHaveValue('48');
  });

  it.each([
    ['verify.403.customer_app_off', 'The app is not open yet'],
    ['verify.403.platform_account', 'This number is a service account'],
  ])('%s closes it as it does after an SMS', async (name, title) => {
    await toBot(byBot({ verify: () => Promise.resolve(fixture(name)) }));
    fireEvent.change(field(), { target: { value: '482193' } });
    expect(await screen.findByRole('heading', { name: title })).toBeInTheDocument();
  });

  it('"Continue" with too few digits says so instead of doing nothing', async () => {
    const port = byBot();
    await toBot(port);
    fireEvent.change(field(), { target: { value: '48' } });
    fireEvent.click(button('Continue'));
    expect(screen.getByRole('alert')).toHaveTextContent('Enter all 6 digits of the code.');
    expect(port.verify).not.toHaveBeenCalled();
    fireEvent.change(field(), { target: { value: '482' } });
    expect(screen.queryByRole('alert')).toBeNull();
  });
});

describe('a code that was sent before the app was killed', () => {
  const sentAt = () => Date.now() - 30_000;
  const bot = (): PendingCode => ({ phone: '901234567', sent: { channel: 'telegram', botUrl: 'https://t.me/rizqim_bot' }, asked: 'auto', sentAt: sentAt(), resendAt: 0 });
  const sms = (): PendingCode => ({ phone: '901234567', sent: { channel: 'sms' }, asked: 'sms', sentAt: sentAt(), resendAt: sentAt() + 60_000 });
  const kept = (port: SignInPort) => vi.mocked(port.keepPendingCode).mock.calls.map(([code]) => code);

  it('is remembered with its number, its way and its times, never with the code', async () => {
    const port = fakePort({ sendCode: vi.fn((_phone, channel) => Promise.resolve(sentTo(channel === 'auto' ? 'telegram' : 'sms'))), verify: () => Promise.resolve(fixture('verify.422.code')) });
    const before = Date.now();
    render(<SignIn port={port} farewell={null} />);
    fireEvent.change(screen.getByLabelText('Your phone number'), { target: { value: '901234567' } });
    fireEvent.click(button('Get a code'));
    fireEvent.change(await screen.findByLabelText('Code from Telegram'), { target: { value: '111222' } });
    await screen.findByRole('alert');
    fireEvent.click(button('Get the code by SMS'));
    await screen.findByLabelText('SMS code');
    expect(kept(port)).toEqual([
      { ...bot(), sentAt: expect.any(Number) },
      { ...sms(), sentAt: expect.any(Number), resendAt: expect.any(Number) },
    ]);
    const [, last] = kept(port);
    expect(last!.sentAt).toBeGreaterThanOrEqual(before);
    expect(last!.resendAt).toBeGreaterThanOrEqual(before + 60_000);
    expect(JSON.stringify(kept(port))).not.toContain('111222');
  });

  it('opens on the bot\'s screen, and signs in without another code', async () => {
    const port = fakePort({ pendingCode: bot });
    render(<SignIn port={port} farewell={null} />);
    fireEvent.click(button('Open Telegram'));
    expect(port.openUrl).toHaveBeenCalledWith('https://t.me/rizqim_bot');
    fireEvent.change(screen.getByLabelText('Code from Telegram'), { target: { value: '482193' } });
    await waitFor(() => expect(port.enter).toHaveBeenCalledTimes(1));
    expect(port.verify).toHaveBeenCalledWith({ phone: '+998901234567', code: '482193', channel: 'telegram' });
    expect(port.sendCode).not.toHaveBeenCalled();
    expect(kept(port)).toEqual([null]);
  });

  it('opens on the SMS screen with what is left of the countdown; "again" asks the way it was asked', async () => {
    const port = fakePort({ pendingCode: sms });
    render(<SignIn port={port} farewell={null} />);
    expect(screen.getByText(/\+998 90 123 45 67/)).toBeInTheDocument();
    expect(screen.getByText(/ (?:29|30) s/)).toBeInTheDocument();
    vi.useFakeTimers({ now: Date.now() + 31_000, toFake: ['Date'] });
    fireEvent.click(await screen.findByRole('button', { name: 'Send the code again' }, { timeout: 3000 }));
    await waitFor(() => expect(port.sendCode).toHaveBeenCalledWith('+998901234567', 'sms'));
  });

  it.each([
    ['Change number', sms],
    ['Back', sms],
    ['Back', bot],
  ])('"%s" gives it up, the number still there', (name, pendingCode) => {
    const port = fakePort({ pendingCode });
    render(<SignIn port={port} farewell={null} />);
    fireEvent.click(button(name));
    expect(screen.getByLabelText('Your phone number')).toHaveValue('90 123 45 67');
    expect(kept(port)).toEqual([null]);
  });

  it.each([
    ['verify.422.code_expired', [null]],
    ['verify.202.approval_required', [null]],
    ['verify.422.code', []],
  ])('%s: kept only while the code may still be right', async (name, expected) => {
    const port = fakePort({ pendingCode: bot, verify: vi.fn(() => Promise.resolve(fixture(name))) });
    render(<SignIn port={port} farewell={null} />);
    fireEvent.change(screen.getByLabelText('Code from Telegram'), { target: { value: '482193' } });
    await (name.includes('422') ? screen.findByRole('alert') : screen.findByText('47'));
    expect(kept(port)).toEqual(expected);
  });
});

describe('Telegram approval', () => {
  const approving = (overrides: Partial<SignInPort> = {}) => fakePort({ verify: () => Promise.resolve(fixture('verify.202.approval_required')), ...overrides });

  it('shows the number and nothing of the account; the way without Telegram is there at once', async () => {
    await enterCode(approving());
    await screen.findByRole('heading', { name: 'Confirm in Telegram' });
    expect(screen.getByText('47')).toBeInTheDocument();
    expect(button("I can't open Telegram")).toBeEnabled();
    expect(document.body.textContent).not.toMatch(/2026|March|Aziz|<approval-token>/);
  });

  it('coming back from Telegram asks at once and goes on to "is it yours"', async () => {
    const back = comeBack();
    const approval = vi.fn(() => Promise.resolve(fixture('approval.200.approved')));
    await enterCode(approving({ approval, onReturn: back.onReturn }));
    await screen.findByText('47');
    await back.now();
    await screen.findByRole('heading', { name: 'This number has an account' });
    expect(screen.getByText(/opened in March 2026/)).toBeInTheDocument();
  });

  it('without Telegram: says what is lost, then opens a new account', async () => {
    const port = approving();
    await enterCode(port);
    await screen.findByText('47');
    fireEvent.click(button("I can't open Telegram"));
    expect(screen.getByRole('alertdialog')).toHaveTextContent('Your old orders and cashback will not be in it');
    expect(port.decline).not.toHaveBeenCalled();
    fireEvent.click(button('Open a new account'));
    await waitFor(() => expect(port.enter).toHaveBeenCalledTimes(1));
    expect(port.decline).toHaveBeenCalledWith({ approval_token: '<approval-token>' });
  });

  it.each([
    ['approval.410.denied', /The sign-in was refused in Telegram/],
    ['approval.410.expired', /The time to confirm in Telegram ran out/],
  ])('%s goes back to the number with the reason, the number still there', async (name, text) => {
    const back = comeBack();
    await enterCode(approving({ approval: () => Promise.resolve(fixture(name)), onReturn: back.onReturn }));
    await screen.findByText('47');
    await back.now();
    expect(await screen.findByRole('alert')).toHaveTextContent(text);
    expect(screen.getByLabelText('Your phone number')).toHaveValue('90 123 45 67');
  });
});

describe('an account opened earlier', () => {
  const claiming = (overrides: Partial<SignInPort> = {}) => fakePort({ verify: () => Promise.resolve(fixture('verify.202.existing_account')), ...overrides });

  it('mine', async () => {
    const port = claiming();
    await enterCode(port);
    fireEvent.click(await screen.findByRole('button', { name: 'Yes, it is mine' }));
    await waitFor(() => expect(port.enter).toHaveBeenCalledTimes(1));
    expect(port.claim).toHaveBeenCalledWith({ claim_token: '<claim-token>', answer: 'mine' });
  });

  it('not mine asks once more, and a limit says when and what else', async () => {
    const port = claiming({ claim: vi.fn(() => Promise.resolve(fixture('claim.429.new_account_limit'))) });
    await enterCode(port);
    fireEvent.click(await screen.findByRole('button', { name: 'No, not mine' }));
    fireEvent.click(button('Open a new account'));
    expect(await screen.findByRole('alert')).toHaveTextContent('You can open another in 28 days');
    expect(port.claim).toHaveBeenCalledWith({ claim_token: '<claim-token>', answer: 'not_mine' });
    expect(button('Yes, it is mine')).toBeEnabled();
  });
});

describe('the rest', () => {
  it('several accounts are told apart by the month only', async () => {
    const port = fakePort({ verify: () => Promise.resolve(fixture('verify.409.account_selection_required')) });
    await enterCode(port);
    fireEvent.click(await screen.findByRole('button', { name: 'Opened in November 2025' }));
    await waitFor(() => expect(port.selectAccount).toHaveBeenCalledWith({ selection_token: '<selection-token>', ref: 'Zm9vYmFyYmF6cXV4MTIzNA' }));
  });

  it.each([
    ['verify.403.customer_app_off', 'The app is not open yet', 'Try again'],
    ['verify.403.platform_account', 'This number is a service account', 'Use another number'],
  ])('%s has a screen of its own with a way back', async (name, title, back) => {
    await enterCode(fakePort({ verify: () => Promise.resolve(fixture(name)) }));
    await screen.findByRole('heading', { name: title });
    fireEvent.click(button(back));
    expect(screen.getByLabelText('Your phone number')).toBeInTheDocument();
  });

  it('"I can\'t sign in" is on every step and opens support', async () => {
    const port = fakePort({ verify: () => Promise.resolve(fixture('verify.202.approval_required')) });
    await enterCode(port);
    await screen.findByText('47');
    fireEvent.click(button("I can't sign in"));
    fireEvent.click(button('Write to support'));
    expect(port.openUrl).toHaveBeenCalledWith('https://t.me/rizqim_bot');
  });

  it('whoever signed out is told so, not that the sign-in has expired', () => {
    render(<SignIn port={fakePort()} farewell="left" />);
    expect(screen.getByRole('status')).toHaveTextContent('You have signed out.');
  });

  it('a sign-out the phone could not write down is said, with what to do', () => {
    render(<SignIn port={fakePort()} farewell="notHeld" />);
    expect(screen.getByRole('status')).toHaveTextContent('Your phone could not save that you signed out');
  });

  it('the language is one tap away and the choice is announced', () => {
    render(<SignIn port={fakePort()} farewell="ended" />);
    expect(screen.getByRole('status')).toHaveTextContent('Your sign-in has expired. Sign in again.');
    expect(button('English')).toHaveAttribute('aria-pressed', 'true');
    fireEvent.click(button('Русский'));
    expect(screen.getByRole('heading', { name: 'Заказывайте еду из ресторанов рядом' })).toBeInTheDocument();
  });
});
