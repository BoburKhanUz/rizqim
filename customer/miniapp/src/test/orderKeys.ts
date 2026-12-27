import abandoned from '../../../../packages/api-spec/fixtures/customer/order.409.attempt_abandoned.json' with { type: 'json' };
import inProgress from '../../../../packages/api-spec/fixtures/customer/attempts.200.in_progress.json' with { type: 'json' };
import notFound from '../../../../packages/api-spec/fixtures/customer/attempts.404.json' with { type: 'json' };

// What the server does with the Idempotency-Key of POST /orders and with GET /checkout/attempts/{key}
// (backend/app/Services/Idempotency/IdempotencyService.php, CheckoutAttemptController.php), for the unit tests
// (lib/checkoutAttempt.random.test.ts) and the browser ones (e2e/checkoutFlow.ts). It knows nothing of the client.

export interface Reply {
  status: number;
  body: unknown;
}

/** An order as the lookup tells it: what it is now, not what it was when it was placed. */
export type PlacedNow = () => { order_uuid: string; order_number: string; status: string; payment_url?: string; payment_expires_at?: string };

/** A request that got the key and is at work. */
export interface Claim {
  key: string;
  until: number;
}

interface Row {
  hash: string | null; // null: the key is dead, no request has it
  until: number | null; // null: done or dead
  reply: Reply | null;
  now: PlacedNow | null;
  expires: number;
}

const KEY_LIFE_MS = 24 * 60 * 60 * 1000;
const LOCK_MS = 60_000;
// The refusals of the middleware itself have no reason
const conflict = (message: string): Reply => ({ status: 409, body: { success: false, message, data: [] } });
const dead = (): Reply => ({ status: 409, body: abandoned });

export class OrderKeys {
  private rows = new Map<string, Row>();
  private clock: () => number;

  constructor(clock: () => number = () => Date.now()) {
    this.clock = clock;
  }

  private row(key: string): Row | undefined {
    const row = this.rows.get(key);
    if (row && row.expires <= this.clock()) {
      this.rows.delete(key);
      return undefined;
    }
    return row;
  }

  /** POST /orders arrives: a claim, to be answered with place() or release(); or its answer already. */
  arrive(key: string, body: unknown): Claim | Reply {
    const hash = JSON.stringify(body);
    const until = this.clock() + LOCK_MS;
    const row = this.row(key);
    if (!row) {
      this.rows.set(key, { hash, until, reply: null, now: null, expires: this.clock() + KEY_LIFE_MS });
      return { key, until };
    }
    if (row.hash === null) return dead();
    if (row.hash !== hash) return conflict("Bu Idempotency-Key boshqa so'rov uchun ishlatilgan. Yangi so'rov uchun yangi kalit yuboring.");
    if (row.reply) return row.reply;
    // The request that had it died, or is slower than its lock
    if (row.until !== null && row.until <= this.clock()) {
      row.until = until;
      return { key, until };
    }
    return conflict("Shu kalit bilan yuborilgan so'rov hali bajarilmoqda. Birozdan so'ng qayta urinib ko'ring.");
  }

  /** The order is written, if the key is still this request's: else nothing is, and the answer says why. */
  place(claim: Claim, write: () => { reply: Reply; now: PlacedNow }): Reply {
    const row = this.row(claim.key);
    if (row?.hash === null) return dead();
    if (!row || row.reply || row.until !== claim.until) return conflict("Shu kalit bilan yuborilgan so'rov boshqa urinishda bajarilmoqda. Birozdan so'ng qayta urinib ko'ring.");
    const { reply, now } = write();
    Object.assign(row, { reply, now, until: null });
    return reply;
  }

  /** Refused (a 422 ...): the key is free again. */
  release(claim: Claim): void {
    const row = this.row(claim.key);
    if (row && !row.reply && row.until === claim.until) this.rows.delete(claim.key);
  }

  /** GET /checkout/attempts/{key}. "Not found" is a promise: the key is dead from then on. */
  lookup(key: string): Reply {
    const row = this.row(key);
    if (row?.now) return { status: 200, body: { success: true, message: 'Success', data: { state: 'placed', ...row.now() } } };
    if (row?.until && row.until > this.clock()) return { status: 200, body: inProgress };
    if (row?.hash !== null) this.rows.set(key, { hash: null, until: null, reply: null, now: null, expires: row?.expires ?? this.clock() + KEY_LIFE_MS });
    return { status: 404, body: notFound };
  }
}
