// LOCAL API TYPES, until @rizqim/api-client is generated from the server that sends the code through the bot
// (POST /auth/phone/send-code and /auth/phone/verify, `channel`). This is the only place that names these fields.

/** send-code `channel`: 'auto' lets the server choose the Telegram bot or an SMS; 'sms' only when the person asks for one. */
export type AskedChannel = 'auto' | 'sms';

/** What send-code adds to its `data`. A server that does not know `channel` adds nothing, and has sent an SMS. */
export interface SentCodeData {
  channel?: 'telegram' | 'sms';
  /** With `telegram`: the bot's address, or null when the server has none to give. */
  bot_url?: string | null;
}

/** verify `channel`: said of a code from the bot only, never of one from an SMS. */
export type ProvedChannel = 'telegram';
