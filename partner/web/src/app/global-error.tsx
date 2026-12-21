'use client';

import { useEffect } from 'react';
import { createTranslator, DEFAULT_LANGUAGE, isLanguage, LANGUAGE_COOKIE } from '@/i18n';
import { reportError } from '@/lib/clientErrors';
import './globals.css';

// Next.js App Router: the root layout itself crashed, so this page replaces it (and brings its own <html>). No providers
// here: the language is read from the rz_lang cookie.
function readLanguage() {
  try {
    const match = document.cookie.match(new RegExp(`(?:^|; )${LANGUAGE_COOKIE}=([^;]*)`));
    return isLanguage(match?.[1]) ? match[1] : DEFAULT_LANGUAGE;
  } catch {
    return DEFAULT_LANGUAGE;
  }
}

export default function GlobalError({ error, reset }: { error: Error & { digest?: string }; reset: () => void }) {
  useEffect(() => {
    reportError(error, 'global-error');
  }, [error]);
  const language = typeof document === 'undefined' ? DEFAULT_LANGUAGE : readLanguage();
  const t = createTranslator(language);
  return (
    <html lang={language}>
      <body className="min-h-screen bg-page text-fg">
        <main className="flex min-h-screen items-center justify-center p-6">
          <div role="alert" className="flex max-w-sm flex-col items-center gap-4 text-center">
            <p className="text-body">{t('unknownError')}</p>
            <button type="button" onClick={reset} className="rounded-control bg-brand px-4 py-2 font-bold text-white">
              {t('retry')}
            </button>
          </div>
        </main>
      </body>
    </html>
  );
}
