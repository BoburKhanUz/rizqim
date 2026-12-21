'use client';

import { useEffect } from 'react';
import { Button } from '@rizqim/ui';
import { FullPageStatus } from '@/components/FullPageStatus';
import { useT } from '@/components/I18nProvider';
import { reportError } from '@/lib/clientErrors';

// Next.js App Router error boundary: a page crashed while rendering. The error goes to our own server (lib/clientErrors.ts,
// no personal data) and the person gets a retry button instead of a blank screen.
export default function ErrorPage({ error, reset }: { error: Error & { digest?: string }; reset: () => void }) {
  const t = useT();
  useEffect(() => {
    reportError(error, 'error-boundary');
  }, [error]);
  return (
    <FullPageStatus>
      <div role="alert" className="flex max-w-sm flex-col items-center gap-4 text-center">
        <p className="text-body text-fg">{t('unknownError')}</p>
        <Button variant="primary" onClick={reset}>
          {t('retry')}
        </Button>
      </div>
    </FullPageStatus>
  );
}
