import type { ReactNode } from 'react';
import { ArrowLeft } from 'lucide-react';
import { useNavigate } from 'react-router-dom';
import { useLanguageStore } from '../../store/languageStore';
import { isTelegramHost } from '../../lib/twa';
import { useLook } from '../../lib/look';
import { cx, IconButton } from '@rizqim/ui';

interface PageHeaderProps {
  title: ReactNode;
  subtitle?: ReactNode;
  // Draw a back arrow. Inside Telegram it is not drawn: Telegram's own BackButton does the job (App wires it)
  back?: boolean;
  action?: ReactNode;
  // The customer's screens: the bigger title of a tab's own page ("Savat")
  large?: boolean;
}

// The top of a screen: optional back arrow, a 20px title (the customer's screens: 21px, or 25px), an optional subtitle and
// action.
export function PageHeader({ title, subtitle, back = false, action, large = false }: PageHeaderProps) {
  const navigate = useNavigate();
  const { t } = useLanguageStore();
  const shop = useLook() === 'shop';
  const showBack = back && !isTelegramHost();
  return (
    <header className={cx('flex items-center', shop ? 'min-h-15 gap-3 pt-3 pb-1' : 'gap-2 py-2')}>
      {showBack && (
        <IconButton
          icon={ArrowLeft}
          label={t('back')}
          className={cx('-ml-2', shop && 'text-fg! [&>svg]:size-[22px]')}
          onClick={() => ((window.history.state?.idx ?? 0) > 0 ? navigate(-1) : navigate('/', { replace: true }))}
        />
      )}
      <div className="min-w-0 flex-1">
        <h1 className={cx('line-clamp-2 break-words text-fg', !shop ? 'text-title font-bold' : large ? 'text-screen font-extrabold' : 'text-heading font-extrabold')}>{title}</h1>
        {subtitle && <p className={cx('truncate text-fg-muted', shop ? 'text-note' : 'text-footnote')}>{subtitle}</p>}
      </div>
      {action}
    </header>
  );
}
