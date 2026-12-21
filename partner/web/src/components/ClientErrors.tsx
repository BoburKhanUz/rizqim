'use client';

import { useEffect } from 'react';
import { configureClientErrors, installClientErrorHandlers } from '@/lib/clientErrors';
import { getSession } from '@/lib/session/client';

// Sets the reporter up once on the client: where to send (the browser's API address) and the global error listeners.
// The access token is read from memory only when a batch goes out; nobody signed in = no token (the endpoint allows it).
export function ClientErrors({ apiBaseUrl }: { apiBaseUrl: string }) {
  useEffect(() => {
    configureClientErrors({ app: 'partner_web', endpoint: `${apiBaseUrl}/v1/client-errors`, getToken: () => getSession()?.accessToken ?? null });
    installClientErrorHandlers();
  }, [apiBaseUrl]);
  return null;
}
