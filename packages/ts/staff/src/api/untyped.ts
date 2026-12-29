import type { StaffApi } from './client';
import { unwrap } from './errors';

// Routes the generated client does not know yet, through its untyped door: the same address, session and errors. The caller
// writes the answer's type down; it becomes the generated one when the spec is regenerated.

interface Init {
  params?: { query?: Record<string, string | number | undefined>; path?: Record<string, string | number>; header?: Record<string, string> };
  body?: unknown;
}
type Call = (path: string, init?: Init) => Promise<{ data?: unknown; error?: unknown; response: Response }>;

export async function untyped<T>(api: StaffApi, method: 'GET' | 'POST', path: string, init: Init = {}): Promise<T> {
  const client = api.client as unknown as Record<'GET' | 'POST', Call>;
  return (unwrap(await client[method](path, init)) as { data: T }).data;
}
