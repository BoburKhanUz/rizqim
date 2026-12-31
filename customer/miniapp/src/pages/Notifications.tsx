import { useEffect } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import { Bell } from 'lucide-react';
import { EmptyState, InlineError, PageHeader, cx } from '../components/ui';
import { PushRow } from '../features/account/PushRow';
import { useAuthStore } from '../store/authStore';
import { useNotifications } from '../hooks/useNotifications';
import { formatDate, formatDateTime, formatTime } from '../lib/format';
import { useLook } from '../lib/look';
import { isCustomerRole } from '../lib/roles';
import { NOTIFICATION_TILE, getNotificationLook } from '../lib/notificationLook';
import { useLanguageStore, type Language } from '../store/languageStore';
import api from '../services/api';
import type { NotificationItem } from '../types';

const isToday = (iso: string) => new Date(iso).toDateString() === new Date().toDateString();

// The customer's feed: rows on the page. Green is for what is done, red for what went wrong; the rest is quiet
function ShopFeed({ notifications, language }: { notifications: NotificationItem[]; language: Language }) {
  return (
    <ul className="flex flex-col divide-y divide-line">
      {notifications.map((notification) => {
        const { icon: Icon, tone } = getNotificationLook(notification.type);
        return (
          <li key={notification.id} className="flex items-start gap-3.5 py-4">
            <span className={cx('flex size-[46px] shrink-0 items-center justify-center rounded-field', tone === 'success' || tone === 'danger' ? NOTIFICATION_TILE[tone] : 'bg-soft text-fg')}>
              <Icon aria-hidden="true" className="size-[22px]" />
            </span>
            <div className="min-w-0 flex-1">
              <div className="flex items-baseline justify-between gap-2">
                <span className="min-w-0 text-item font-bold break-words select-text">{notification.title}</span>
                <time dateTime={notification.sent_at} title={formatDateTime(notification.sent_at, language)} className="shrink-0 text-footnote whitespace-nowrap text-fg-muted">
                  {isToday(notification.sent_at) ? formatTime(notification.sent_at) : formatDate(notification.sent_at, language)}
                </time>
              </div>
              <p className="mt-0.5 text-body break-words text-fg-muted select-text">{notification.message}</p>
            </div>
          </li>
        );
      })}
    </ul>
  );
}

function NotificationsSkeleton() {
  return (
    <div className="flex flex-col gap-3 animate-pulse" aria-hidden="true">
      {[1, 2, 3].map((n) => (
        <div key={n} className="flex gap-3 rounded-card border border-line bg-surface p-4">
          <div className="size-10 shrink-0 rounded-control bg-surface-2" />
          <div className="flex flex-1 flex-col gap-2">
            <div className="h-4 w-1/2 rounded-control bg-surface-2" />
            <div className="h-3 w-full rounded-control bg-surface-2" />
          </div>
        </div>
      ))}
    </div>
  );
}

// The customer's and the staff's notification feed (GET /notifications).
export default function Notifications() {
  const { t, language } = useLanguageStore();
  const shop = useLook() === 'shop';
  const queryClient = useQueryClient();
  const role = useAuthStore((state) => state.user?.role);
  const isStaff = !isCustomerRole(role);
  const { data: notifications = [], isLoading, isError, refetch, isRefetching } = useNotifications();

  // Looking at the feed reads it: the bell on the profile only shows what has not been seen
  const hasUnread = notifications.some((notification) => !notification.is_read);
  useEffect(() => {
    if (!hasUnread) return;
    api
      .post('/notifications/read')
      .then(() => queryClient.invalidateQueries({ queryKey: ['notifications'] }))
      .catch(() => undefined); // the feed itself is shown either way
  }, [hasUnread, queryClient]);

  return (
    <div className={shop ? 'flex flex-col gap-2 px-5 pb-4 animate-fade-in' : 'flex flex-col gap-4 px-4 pb-4 pt-2 animate-fade-in'}>
      <PageHeader title={t('notificationsTitle')} subtitle={!shop && notifications.length > 0 ? t('notificationsCount', { n: notifications.length }) : undefined} back />

      <PushRow />

      {isLoading ? (
        <NotificationsSkeleton />
      ) : isError && notifications.length === 0 ? (
        <InlineError retrying={isRefetching} onRetry={() => void refetch()} />
      ) : notifications.length === 0 ? (
        <EmptyState
          icon={Bell}
          title={t('notificationsEmptyTitle')}
          text={isStaff ? t('notificationsEmptyStaff') : t('notificationsEmptyCustomer')}
        />
      ) : shop ? (
        <ShopFeed notifications={notifications} language={language} />
      ) : (
        <ul className="flex flex-col gap-3">
          {notifications.map((notification) => {
            const { icon: Icon, tone } = getNotificationLook(notification.type);
            return (
              <li key={notification.id} className="flex items-start gap-3 rounded-card border border-line bg-surface p-4">
                <span className={cx('flex size-10 shrink-0 items-center justify-center rounded-control', NOTIFICATION_TILE[tone])}>
                  <Icon aria-hidden="true" className="size-5" />
                </span>
                <div className="min-w-0 flex-1">
                  <div className="flex items-start justify-between gap-2">
                    <span className="select-text break-words text-body font-bold text-fg">{notification.title}</span>
                    <time dateTime={notification.sent_at} className="shrink-0 whitespace-nowrap text-caption text-fg-muted">
                      {formatDateTime(notification.sent_at)}
                    </time>
                  </div>
                  <p className="mt-0.5 select-text break-words text-footnote text-fg-muted">{notification.message}</p>
                </div>
              </li>
            );
          })}
        </ul>
      )}
    </div>
  );
}
