import type { operations } from '@rizqim/api-client';

type SendCode = operations['phoneLogin.sendCode'];
type Verify = operations['phoneLogin.verify'];

/** send-code `channel`: 'auto' lets the server choose the Telegram bot or an SMS; 'sms' only when the person asks for one. */
export type AskedChannel = NonNullable<SendCode['requestBody']['content']['application/json']['channel']>;

/** `data` of send-code. A server that does not know `channel` leaves it out, and has sent an SMS. */
export type SentCodeData = SendCode['responses'][200]['content']['application/json']['data'];

/** verify `channel`: said of a code from the bot only, never of one from an SMS. */
export type ProvedChannel = NonNullable<Verify['requestBody']['content']['application/json']['channel']>;
