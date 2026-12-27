import { Send } from 'lucide-react';
import { buttonClasses } from '@rizqim/ui';

// Gorgeous Premium Blocker for Direct Web Visits
export const OnlyTelegramBlocker = () => {
  const botUsername = import.meta.env.VITE_BOT_USERNAME || 'rizqimbot';
  const botLink = `https://t.me/${botUsername}`;

  // A plain browser: the app only works inside Telegram (it signs in with Telegram's launch data)
  return (
    <div className="fixed inset-0 z-50 flex flex-col items-center justify-center bg-page p-inset-screen text-center">
      <div className="flex w-full max-w-sm flex-col items-center gap-5 rounded-sheet border border-line bg-surface p-8 shadow-xl">
        <span className="flex size-16 items-center justify-center rounded-full bg-brand text-on-brand">
          <Send aria-hidden="true" className="size-8" />
        </span>
        <div className="flex flex-col gap-2">
          <h2 className="text-title font-bold text-fg">Telegram Mini App</h2>
          <p className="text-body text-fg-muted">
            Rizqim faqat Telegram ichida ishlaydi. Ilovani botimiz orqali oching.
          </p>
        </div>
        <a href={botLink} target="_blank" rel="noopener noreferrer" className={buttonClasses({ size: 'lg', fullWidth: true })}>
          Bot orqali ochish
        </a>
      </div>
    </div>
  );
};
