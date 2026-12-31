import { useEffect, useState } from 'react';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import { Link, useMatch, useNavigate } from 'react-router-dom';
import { PackageOpen } from 'lucide-react';
import { NO_ORDERS, ORDERS_KEY, useOrderHistory, useOrders } from '../hooks/useOrders';
import { useLanguageStore } from '../store/languageStore';
import { useAuthStore } from '../store/authStore';
import { CustomerCancelDialog } from '../components/CancelDialogs';
import { BAND, shopButtonClasses } from '../components/look';
import { LoadMoreOrders, TruncatedOrdersNotice } from '../components/OrderListParts';
import { cx, InlineError, PageHeader } from '../components/ui';
import { OrderHero } from '../features/orders/OrderHero';
import { OrderNotFound, OrderPage } from '../features/orders/OrderPage';
import { OrderRow } from '../features/orders/OrderRow';
import { RatePage } from '../features/orders/RatePage';
import { forgetPushedOrder, usePushedOrderStore } from '../features/orders/pushedOrder';
import { usePayOrder } from '../features/orders/usePayOrder';
import { getCancelErrorMessage } from '../lib/cancelReasons';
import { hapticFeedback } from '../lib/telegram';
import { logApiError } from '../lib/apiError';
import api from '../services/api';
import type { Order } from '../types';

// How far back an order opened by its address alone is looked for (a reload of its page)
const LOOK_BACK = 100;

// An order as large as the first one will be, and a few lines of the history
function OrdersSkeleton() {
  return (
    <div className="flex animate-pulse flex-col motion-reduce:animate-none" aria-hidden="true">
      <div className="flex flex-col gap-3 rounded-photo bg-soft p-5">
        <div className="h-4 w-40 rounded-control bg-track" />
        <div className="h-8 w-56 max-w-full rounded-control bg-track" />
        <div className="h-4 w-full rounded-control bg-track" />
      </div>
      {[1, 2, 3].map((n) => (
        <div key={n} className="flex items-center gap-3.5 py-2.5">
          <div className="size-[54px] rounded-field bg-soft" />
          <div className="flex flex-1 flex-col gap-2">
            <div className="h-4 w-32 rounded-control bg-soft" />
            <div className="h-3 w-44 max-w-full rounded-control bg-soft" />
          </div>
        </div>
      ))}
    </div>
  );
}

// /orders: the open orders and the history below them; /orders/<uuid>: one of them; /orders/<uuid>/rate: how it was
export default function Orders() {
  const { t, language } = useLanguageStore();
  const queryClient = useQueryClient();
  const navigate = useNavigate();
  const isAuthenticated = useAuthStore((state) => state.isAuthenticated);
  const rating = useMatch('/orders/:uuid/rate');
  const page = useMatch('/orders/:uuid');
  const uuid = (rating ?? page)?.params.uuid?.toLowerCase() ?? null;
  const paying = usePayOrder();

  // The open orders (polled / pushed) and, below them, the finished ones a page at a time
  const { data: active, isLoading: isLoadingActive, error, refetch: refetchActive, isRefetching: isRefetchingActive, isFetching: isFetchingActive, dataUpdatedAt: activeReadAt } = useOrders();
  const history = useOrderHistory('customer', { enabled: isAuthenticated });
  const activeOrders = active?.orders ?? NO_ORDERS;
  const historyOrders = history.orders;
  const hasOrders = activeOrders.length > 0 || historyOrders.length > 0;
  const isLoading = isLoadingActive || history.isLoading;
  const failed = !!error || history.isError;
  const find = (wanted: string) => {
    const isIt = (order: Order) => order.uuid.toLowerCase() === wanted;
    return activeOrders.find(isIt) ?? historyOrders.find(isIt);
  };

  // The order of a tapped notification (the installed app): opened once. Not in the lists read after the tap (somebody
  // else's, or long ago): only the lists are shown
  const wish = usePushedOrderStore((state) => state.wish);
  const wished = wish ? find(wish.uuid)?.uuid : undefined;
  const isReadSince = (at: number) =>
    !isFetchingActive && !history.isFetching && (activeReadAt >= at || !!error) && (history.dataUpdatedAt >= at || history.isError);
  const wishIsDone = wish !== null && isReadSince(wish.at);
  useEffect(() => {
    if (!wish) return;
    if (wished) {
      forgetPushedOrder(wish);
      navigate(`/orders/${wished}`);
    } else if (wishIsDone) forgetPushedOrder(wish);
  }, [wish, wished, wishIsDone, navigate]);

  // The order of this page. One that has just ended is in neither list for a moment: the last known one stays till then
  const found = uuid ? find(uuid) : undefined;
  const [last, setLast] = useState<Order | null>(null);
  if (found && found !== last) setLast(found);
  const order = found ?? (last && last.uuid.toLowerCase() === uuid && (isFetchingActive || history.isFetching) ? last : undefined);
  const { hasNextPage, isFetching: isFetchingHistory, isFetchNextPageError, fetchNextPage } = history;
  const loaded = historyOrders.length;
  const lookFurther = uuid !== null && !order && hasNextPage && !isFetchNextPageError && loaded < LOOK_BACK;
  useEffect(() => {
    if (lookFurther && !isFetchingHistory) void fetchNextPage();
  }, [lookFurther, loaded, isFetchingHistory, fetchNextPage]); // `loaded`: a page came, and it was not on it

  // Cancelling an order of one's own
  const [cancelTarget, setCancelTarget] = useState<Order | null>(null);
  const [cancelError, setCancelError] = useState<string | null>(null);
  const cancelMutation = useMutation({
    mutationFn: async ({ uuid, note }: { uuid: string; note: string }) => {
      const response = await api.post(`/orders/${uuid}/cancel`, { reason: 'customer_request', ...(note ? { note } : {}) });
      return response.data;
    },
    onSuccess: () => {
      hapticFeedback('success');
      setCancelTarget(null);
      setCancelError(null);
      void queryClient.invalidateQueries({ queryKey: ORDERS_KEY });
    },
    onError: (err) => {
      logApiError('Failed to cancel order:', err);
      hapticFeedback('error');
      setCancelError(getCancelErrorMessage(err, language));
      // The order may have moved on (accepted, paid) since the list was loaded: show what it is now
      void queryClient.invalidateQueries({ queryKey: ORDERS_KEY });
    },
  });

  const openCancelDialog = (target: Order) => {
    hapticFeedback('light');
    cancelMutation.reset();
    setCancelError(null);
    setCancelTarget(target);
  };

  const closeCancelDialog = () => {
    if (cancelMutation.isPending) return;
    setCancelTarget(null);
    setCancelError(null);
  };

  const loadError = (
    <InlineError
      retrying={isRefetchingActive || history.isRefetching}
      onRetry={() => {
        void refetchActive();
        void history.refetch();
      }}
    />
  );

  if (uuid) {
    if (order && rating && order.status === 'delivered') return <RatePage key={order.uuid} order={order} />;
    if (!order && !failed && !isLoading && !lookFurther && !history.isFetching) return <OrderNotFound />;
    return (
      <>
        {order ? (
          <OrderPage order={order} paying={paying} onCancel={openCancelDialog} />
        ) : (
          <div className="px-5 pb-4">
            <PageHeader back title={t('myOrders')} />
            {failed ? loadError : <OrdersSkeleton />}
          </div>
        )}
        {cancelTarget && (
          <CustomerCancelDialog
            paid={cancelTarget.payment_status === 'paid'}
            isPending={cancelMutation.isPending}
            error={cancelError}
            onClose={closeCancelDialog}
            onConfirm={(note) => cancelMutation.mutate({ uuid: cancelTarget.uuid, note })}
          />
        )}
      </>
    );
  }

  return (
    <div className="flex flex-col px-5 pb-4">
      {/* With an order on its way the first words of the page are where it is */}
      {activeOrders.length > 0 ? <h1 className="sr-only">{t('myOrders')}</h1> : <PageHeader large title={t('myOrders')} />}

      {failed && !hasOrders ? (
        loadError
      ) : isLoading && !hasOrders ? (
        <OrdersSkeleton />
      ) : !hasOrders ? (
        <div className="flex flex-col items-center gap-2 py-14 text-center">
          <span aria-hidden="true" className="mb-3 flex size-[116px] items-center justify-center rounded-full bg-soft">
            <PackageOpen className="size-12" />
          </span>
          <h2 className="text-heading font-extrabold break-words">{t('ordersEmptyTitle')}</h2>
          <p className="max-w-xs text-item break-words text-fg-muted">{t('ordersEmptyText')}</p>
          <Link to="/" onClick={() => hapticFeedback('light')} className={shopButtonClasses({ kind: 'main', className: 'mt-4 px-8' })}>
            {t('ordersToCatalog')}
          </Link>
        </div>
      ) : (
        <>
          {active?.truncated && <TruncatedOrdersNotice variant="customer" />}

          {activeOrders.length > 0 && (
            <section aria-label={t('ordersActive')} className="flex flex-col">
              {activeOrders.map((one) => <OrderHero key={one.id} order={one} paying={paying} />)}
            </section>
          )}

          {historyOrders.length > 0 && (
            <section aria-label={t('ordersHistoryLabel')} className={cx(activeOrders.length > 0 && BAND, 'pt-3.5')}>
              <h2 className="mb-0.5 text-main font-extrabold break-words">{t('ordersHistory')}</h2>
              {historyOrders.map((one) => <OrderRow key={one.id} order={one} />)}
            </section>
          )}

          <LoadMoreOrders
            variant="customer"
            hasNextPage={history.hasNextPage}
            isFetchingNextPage={history.isFetchingNextPage}
            isFetching={history.isFetching}
            isError={history.isFetchNextPageError}
            loadedCount={historyOrders.length}
            onLoadMore={() => void history.fetchNextPage()}
          />
        </>
      )}
    </div>
  );
}
