import type { SentCode } from './answers';
import type { AskedChannel } from './codeChannel';

/** How long the server takes a code, from the bot and from an SMS alike (PhoneOtpService::CODE_TTL_SECONDS). No answer says it. */
export const CODE_LIFE_MS = 5 * 60_000;

/**
 * A code that was sent and not used yet. Phones kill the app while the person looks for the code in Telegram or among the
 * SMS: opened again it goes on from here. The code itself is never part of it.
 */
export interface PendingCode {
  /** Nine digits, without +998. */
  phone: string;
  sent: SentCode;
  /** How it was asked for: "send again" asks the same way. */
  asked: AskedChannel;
  sentAt: number;
  /** When an SMS may be asked for again; 0: at once. */
  resendAt: number;
  /** When the last text was copied that was looked at for the code: none is tried twice. */
  clipAt?: number;
  /**
   * A copied code was refused: the later ones are only put in the boxes. Another app may write a new one at every return, and
   * each guess is one of the few the server allows.
   */
  clipRefused?: boolean;
}

export const isAlive = ({ sentAt }: PendingCode, now = Date.now()): boolean =>
  // From the future: the phone's clock was set back, and nobody knows how old it is
  sentAt <= now && now < sentAt + CODE_LIFE_MS;

const isRecord = (value: unknown): value is Record<string, unknown> => typeof value === 'object' && value !== null;

/** What was kept, as text. Damaged, of another shape or too old: null. */
export function readPendingCode(text: string | null, now = Date.now()): PendingCode | null {
  let kept: unknown;
  try {
    kept = JSON.parse(text ?? 'null');
  } catch {
    return null;
  }
  if (!isRecord(kept) || !isRecord(kept.sent)) return null;
  const { phone, asked, sentAt, resendAt, clipAt, clipRefused, sent } = kept;
  if (typeof phone !== 'string' || !/^\d{9}$/.test(phone) || (asked !== 'auto' && asked !== 'sms')) return null;
  if (typeof sentAt !== 'number' || typeof resendAt !== 'number' || resendAt > sentAt + CODE_LIFE_MS) return null;
  let where: SentCode;
  if (sent.channel === 'sms') where = { channel: 'sms' };
  else if (sent.channel === 'telegram') where = { channel: 'telegram', botUrl: typeof sent.botUrl === 'string' && sent.botUrl.startsWith('https://') ? sent.botUrl : null };
  else return null;
  const code: PendingCode = {
    phone,
    asked,
    sentAt,
    resendAt,
    sent: where,
    ...(typeof clipAt === 'number' && { clipAt }),
    ...(clipRefused === true && { clipRefused }),
  };
  return isAlive(code, now) ? code : null;
}
