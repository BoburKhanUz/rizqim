// The sign-in screens' way to the native plugin and the server (features/signin/port.ts). The steps that may answer with a
// session go through the plugin; only "send me a code" is an ordinary request.
import { isAxiosError, type AxiosResponse } from 'axios';
import type { ServerAnswer } from '../../../features/signin/answers';
import type { SignInPort } from '../../../features/signin/port';
import { authClient } from '../../../services/authClient';
import { onPageVisible } from '../../visibility';
import { loadAppConfig, supportUrl } from '../gate/appConfig';
import { native } from '../native';
import { sessionBridge } from '../session/bridge';
import { beginSession } from '../session/session';
import { listenForCopiedCode } from './copiedCode';
import { keepPendingCode, pendingCode } from './pendingCode';

const isRecord = (value: unknown): value is Record<string, unknown> => typeof value === 'object' && value !== null && !Array.isArray(value);

/** An axios answer, or the refusal it threw, in the shape the plugin answers with. */
export function toServerAnswer(response: AxiosResponse<unknown> | undefined): ServerAnswer {
  if (!response) return { status: 0, data: null, message: '', retryAfter: null };
  const body = isRecord(response.data) ? response.data : {};
  const wait = Number((response.headers as Record<string, unknown> | undefined)?.['retry-after'] ?? NaN);
  return {
    status: response.status,
    data: isRecord(body.data) ? body.data : null,
    message: typeof body.message === 'string' ? body.message : '',
    retryAfter: Number.isFinite(wait) ? wait : null,
  };
}

export const answerOf = (request: Promise<AxiosResponse<unknown>>): Promise<ServerAnswer> =>
  request.then(toServerAnswer, (error: unknown) => toServerAnswer(isAxiosError(error) ? error.response : undefined));

export const signInPort: SignInPort = {
  ready: async () => {
    const config = await loadAppConfig();
    if (!config.known) return 'unknown';
    if (!config.enabled) return 'off';
    return config.release === 'outdated' ? 'outdated' : 'open';
  },
  sendCode: (phone, channel) => answerOf(authClient.post('/auth/phone/send-code', { phone, client: 'customer_mobile', channel }, { timeout: 20_000 })),
  verify: (input) => sessionBridge().verify(input),
  selectAccount: (input) => sessionBridge().selectAccount(input),
  approval: (input) => sessionBridge().approval(input),
  decline: (input) => sessionBridge().decline(input),
  claim: (input) => sessionBridge().claim(input),
  enter: beginSession,
  listenForCode: (onCode) => sessionBridge().listenForCode?.(onCode) ?? (() => {}),
  listenForCopiedCode,
  onReturn: (listener) => {
    const stops = [native().onActive(listener), onPageVisible(listener)];
    return () => stops.forEach((stop) => stop());
  },
  supportUrl,
  openUrl: (url) => native().openExternal(url),
  pendingCode,
  keepPendingCode,
};
