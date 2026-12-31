import { useEffect, useState } from 'react';
import { Bell, CircleHelp, Gift, Globe, MapPin, MessageSquare, Pencil } from 'lucide-react';
import { Link } from 'react-router-dom';
import { ListRow, NightCard } from '../../components/look';
import { FOCUS } from '../../components/look/classes';
import { cx } from '../../components/ui';
import { useNotifications } from '../../hooks/useNotifications';
import { fetchOrdersPage } from '../../hooks/useOrders';
import { profileTexts } from '../../i18n/extra/profile';
import { logApiError } from '../../lib/apiError';
import { formatMoney } from '../../lib/format';
import { getUzPhoneDigits } from '../../lib/phone';
import { hapticFeedback } from '../../lib/telegram';
import { useAuthStore } from '../../store/authStore';
import { useLanguageStore } from '../../store/languageStore';
import { useAddressStore } from '../../store/useAddressStore';
import { maskedPhone } from '../signin/words';
import { Avatar } from './Avatar';
import { INVITE_BONUS } from './invite';

const DELIVERED_PAGE_SIZE = 50; // the most the backend serves per page
const REGULAR_FROM = 3;

// The newest finished orders, one page of them: a long history shows as "N+". Null until it is known
function useDelivered(): { count: number; more: boolean } | null {
  const [delivered, setDelivered] = useState<{ count: number; more: boolean } | null>(null);
  useEffect(() => {
    let gone = false;
    fetchOrdersPage(null, DELIVERED_PAGE_SIZE)
      .then((page) => {
        if (!gone) setDelivered({ count: page.orders.filter((order) => order.status === 'delivered').length, more: page.nextCursor !== null });
      })
      .catch((err: unknown) => logApiError('Failed to load orders:', err));
    return () => {
      gone = true;
    };
  }, []);
  return delivered;
}

// The profile tab: who it is, the cashback, and the way to everything else of the person's own
export function ProfileHome() {
  const { t, language } = useLanguageStore();
  const tx = profileTexts.use();
  const user = useAuthStore((state) => state.user);
  const addresses = useAddressStore((state) => state.addresses.length);
  const unread = useNotifications().data?.filter((item) => !item.is_read).length ?? 0;
  const delivered = useDelivered();
  const balance = user?.balance ?? 0;
  const digits = getUzPhoneDigits(user?.phone);
  const phone = digits ? maskedPhone(digits) : user?.phone;
  const tap = () => hapticFeedback('light');

  return (
    <div className="flex flex-col px-5 pb-4 animate-fade-in">
      <header className="flex items-center gap-3.5 pt-4">
        <Avatar name={user?.name} className="size-[58px] text-title" />
        <div className="min-w-0 flex-1">
          <h1 className="text-heading font-extrabold break-words">{user?.name || t('profileGuest')}</h1>
          {phone && <p className="text-body text-fg-muted select-text">{phone}</p>}
        </div>
        <Link
          to="/profile/info"
          aria-label={t('profileEdit')}
          title={t('profileEdit')}
          onClick={tap}
          className={cx('flex size-11 shrink-0 items-center justify-center rounded-full bg-soft', FOCUS)}
        >
          <Pencil aria-hidden="true" className="size-5" />
        </Link>
      </header>

      <NightCard className="mt-5 flex min-h-[172px] flex-col">
        <span className="text-body font-semibold">{tx('cashback')}</span>
        {/* Review 1: a referral bonus taken back after it was spent leaves a debt (below zero), paid off by the next bonus */}
        <p data-testid="profile-cashback" className={cx('text-[38px]/[46px] font-extrabold break-words', balance < 0 && 'text-danger')}>
          {balance < 0 ? `−${formatMoney(-balance, language)}` : formatMoney(balance, language)}
        </p>
        {balance !== 0 && <p className="mt-auto max-w-[270px] pt-3 text-body">{balance < 0 ? t('profileCashbackDebt') : tx('cashbackUse')}</p>}
      </NightCard>

      {/* Nothing delivered yet: nothing to say */}
      {delivered?.count !== 0 && (
        <Link to="/orders" onClick={tap} className={cx('mt-3.5 flex min-h-[58px] flex-wrap items-center justify-between gap-x-3 rounded-button bg-soft px-4 py-2', FOCUS)}>
          <span className="text-item font-bold">{delivered ? tx('delivered', { n: `${delivered.count}${delivered.more ? '+' : ''}` }) : tx('orders')}</span>
          {delivered && delivered.count >= REGULAR_FROM && <span className="text-note font-bold">{t('profilePremium')}</span>}
        </Link>
      )}

      <nav aria-label={t('nav_profile')} className="mt-2 flex flex-col divide-y divide-line">
        <ListRow icon={MapPin} title={tx('addresses')} value={addresses > 0 && tx('pieces', { n: addresses })} to="/profile/addresses" onClick={tap} />
        <ListRow icon={Gift} title={tx('invite')} value={`+${formatMoney(INVITE_BONUS, language)}`} to="/profile/invite" onClick={tap} />
        <ListRow
          icon={Bell}
          title={t('notificationsTitle')}
          value={unread > 0 && <span className="font-bold text-fg">{tx('unread', { n: unread > 9 ? '9+' : unread })}</span>}
          to="/notifications"
          onClick={tap}
        />
        <ListRow icon={MessageSquare} title={tx('complaints')} to="/complaints" onClick={tap} />
        <ListRow icon={Globe} title={tx('settings')} value={tx('settingsHint')} to="/profile/settings" onClick={tap} />
        <ListRow icon={CircleHelp} title={tx('help')} to="/profile/settings" onClick={tap} />
      </nav>
    </div>
  );
}
