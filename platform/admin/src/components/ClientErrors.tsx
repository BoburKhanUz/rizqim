'use client';

import { useEffect } from 'react';
import { configureClientErrors, installClientErrorHandlers } from '@/lib/clientErrors';

// Sets the reporter up once on the client. The report goes through this app's own proxy, which adds the session (httpOnly
// cookie) when there is one; the page never sees the token.
export function ClientErrors() {
  useEffect(() => {
    configureClientErrors({ app: 'platform_admin', endpoint: '/api/backend/v1/client-errors', credentials: 'same-origin' });
    installClientErrorHandlers();
  }, []);
  return null;
}
