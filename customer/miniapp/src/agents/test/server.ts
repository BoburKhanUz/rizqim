import { vi } from 'vitest';
import { answer, fixture } from './fixtures';

interface Sent {
  method: string;
  path: string;
  body: Record<string, unknown> | FormData | null;
  key: string | null;
}

/** An answer written out whole. */
interface Said {
  status: number;
  response: object;
}

/** The agents' API for a test: what each "GET /today" (or "GET /pay?month=2027-01") answers is a fixture's name, data or a whole answer; what is not named gets no answer. */
export class Server {
  online = true;
  sent: Sent[] = [];
  answers: Record<string, string | object>;

  constructor(answers: Record<string, string | object> = {}) {
    this.answers = { 'POST /session': 'agents.session', 'GET /me': 'agents.me', 'GET /pay': 'agents.pay.unset', ...answers };
    vi.stubGlobal('fetch', vi.fn((url: string, init: RequestInit) => this.take(url, init)));
  }

  to = (method: string, end: string) => this.sent.filter((it) => it.method === method && it.path.endsWith(end));

  private async take(url: string, { method = 'GET', body, headers }: RequestInit): Promise<Response> {
    if (!this.online) throw new TypeError('Failed to fetch');
    const { pathname, search } = new URL(url, 'http://localhost');
    const path = pathname.replace('/api/v1/agents', '');
    this.sent.push({ method, path, body: typeof body === 'string' ? JSON.parse(body) : ((body as FormData | undefined) ?? null), key: (headers as Record<string, string>)['Idempotency-Key'] ?? null });
    const found = this.answers[`${method} ${path}${search}`] ?? this.answers[`${method} ${path}`] ?? this.answers[`${method} ${path.replace(/[0-9a-f-]{36}/, ':uuid')}`];
    if (found === undefined) throw new TypeError(`No answer for ${method} ${path}`);
    const { status, response } = typeof found === 'string' ? fixture(found) : 'response' in found ? (found as Said) : { status: 200, response: { success: true, message: '', data: found } };
    return new Response(JSON.stringify(response), { status, headers: { 'Content-Type': 'application/json' } });
  }
}

/** A place as the server has it, with changes. */
export const placeWith = (name: string, changes: object = {}) => ({ ...answer<object>(name), ...changes });
