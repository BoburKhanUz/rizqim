import { isAxiosError } from 'axios';
import type { ServerAnswer } from '../signin/answers';

const record = (value: unknown): Record<string, unknown> | null =>
  typeof value === 'object' && value !== null && !Array.isArray(value) ? (value as Record<string, unknown>) : null;

/** For a request that is waited for with no way back meanwhile: given up then, as if there was no connection. */
export const WAIT_AT_MOST = { timeout: 20_000 };

/** A request to our API as the sign-in's readers take it (features/signin/answers.ts); never rejects. */
export async function answerOf(request: Promise<{ status?: number; data?: unknown }>): Promise<ServerAnswer> {
  const read = (status: number, body: unknown, retryAfter: unknown = null): ServerAnswer => ({
    status,
    data: record(record(body)?.data),
    message: String(record(body)?.message ?? ''),
    retryAfter: Number(retryAfter) > 0 ? Number(retryAfter) : null,
  });
  try {
    const { status, data } = await request;
    return read(status ?? 200, data);
  } catch (error) {
    const response = isAxiosError(error) ? error.response : undefined;
    return response ? read(response.status, response.data, (response.headers as Record<string, unknown> | undefined)?.['retry-after']) : read(0, null);
  }
}
