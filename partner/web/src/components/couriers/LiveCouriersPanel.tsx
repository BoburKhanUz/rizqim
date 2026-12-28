'use client';

import { useState } from 'react';
import { Bike, TriangleAlert, Users } from 'lucide-react';
import { Button, Card, CardSkeletons, ConfirmDialog, EmptyState, InlineError } from '@rizqim/ui';
import { dispatchErrorText, isStaffApiError, useEndCourierShift, useLiveCouriers, type LiveCourier } from '@rizqim/staff';
import { useI18n } from '../I18nProvider';
import { useLiveOrders } from '../shell/LiveOrders';
import { signOf } from './cash/money';
import { balanceText, courierErrorText } from './cash/words';
import { Part, StaleNote } from './parts';

// The orders a courier still has, named by the refusal to end their shift (409 `active_deliveries`)
function blockingCodes(error: unknown): string[] {
  if (!isStaffApiError(error) || error.reason !== 'active_deliveries') return [];
  const deliveries = (error.body as { data?: { deliveries?: unknown } }).data?.deliveries;
  return Array.isArray(deliveries) ? deliveries.flatMap((one: { order_code?: unknown }) => (typeof one.order_code === 'string' ? [one.order_code] : [])) : [];
}

// Who is on shift now and with how many orders. The store's list has no branches: a branch-bound person gets their own
export function LiveCouriersPanel({ onDone }: { onDone: (message: string | null) => void }) {
  const { t, language } = useI18n();
  const { courierPollInterval } = useLiveOrders();
  const couriers = useLiveCouriers({ refetchInterval: courierPollInterval });
  const end = useEndCourierShift();
  const [asking, setAsking] = useState<LiveCourier | null>(null);

  const all = couriers.data ?? [];
  const onShift = all.filter((one) => one.on_shift);
  const off = all.filter((one) => !one.on_shift);
  const codes = blockingCodes(end.error);

  return (
    <Part title={t('cour_shift_title')}>
      <StaleNote show={couriers.isError && couriers.data !== undefined} />
      {couriers.isError && !couriers.data ? (
        <InlineError title={t('loadErrorTitle')} message={dispatchErrorText(couriers.error, language)} retryLabel={t('retry')} retrying={couriers.isFetching} onRetry={() => void couriers.refetch()} />
      ) : !couriers.data ? (
        <CardSkeletons count={1} lines={2} label={t('loading')} />
      ) : all.length === 0 ? (
        <Card>
          <EmptyState icon={Users} title={t('cour_shift_noCouriers')} text={t('cour_shift_noCouriersText')} className="py-6" />
        </Card>
      ) : (
        <>
          {onShift.length === 0 ? (
            <Card className="flex flex-col gap-1">
              <p className="text-body font-bold text-fg">{t('cour_shift_none')}</p>
              <p className="text-footnote text-fg-muted">{t('cour_shift_noneText')}</p>
            </Card>
          ) : (
            <ul aria-label={t('cour_shift_title')} className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
              {onShift.map((one) => (
                <li key={one.courier.id}>
                  <Card className="flex h-full flex-col gap-3">
                    <div className="flex items-center gap-3">
                      <span aria-hidden="true" className="flex size-10 shrink-0 items-center justify-center rounded-full bg-success-soft text-success-soft-fg">
                        <Bike className="size-5" />
                      </span>
                      <div className="min-w-0">
                        <p className="break-words text-body font-bold text-fg">{one.courier.name}</p>
                        <p className="text-footnote text-fg-muted">{one.active_deliveries > 0 ? t('cour_shift_orders', { n: one.active_deliveries }) : t('cour_shift_free')}</p>
                      </div>
                    </div>
                    {/* The server sends it only where the cash is kept, and only to somebody with courier_cash.manage */}
                    {one.cash_balance !== undefined && signOf(one.cash_balance) !== 0 && <p className="text-footnote font-medium text-fg">{balanceText(one.cash_balance, t, language)}</p>}
                    {one.needs_reassign && (
                      <p className="flex items-start gap-2 rounded-control bg-warning-soft px-3 py-2 text-footnote font-bold text-warning-soft-fg">
                        <TriangleAlert aria-hidden="true" className="mt-0.5 size-4 shrink-0" />
                        {t('cour_shift_gone')}
                      </p>
                    )}
                    <Button
                      variant="secondary"
                      className="mt-auto"
                      aria-label={t('cour_shift_endAria', { name: one.courier.name })}
                      onClick={() => {
                        onDone(null);
                        end.reset();
                        setAsking(one);
                      }}
                    >
                      {t('cour_shift_end')}
                    </Button>
                  </Card>
                </li>
              ))}
            </ul>
          )}
          {off.length > 0 && <p className="text-footnote text-fg-muted">{t('cour_shift_off', { names: off.map((one) => one.courier.name).join(', ') })}</p>}
        </>
      )}

      {asking && (
        <ConfirmDialog
          title={t('cour_shift_endTitle', { name: asking.courier.name })}
          text={t('cour_shift_endText')}
          confirmLabel={t('cour_shift_end')}
          cancelLabel={t('cour_dec_back')}
          closeLabel={t('cour_dec_close')}
          busy={end.isPending}
          error={end.error ? courierErrorText(end.error, t, language) : null}
          extra={
            <>
              {asking.cash_balance !== undefined && signOf(asking.cash_balance) !== 0 && <p className="text-footnote text-fg">{t('cour_cash_endShift', { balance: balanceText(asking.cash_balance, t, language) })}</p>}
              {codes.length > 0 && <p className="text-footnote font-bold text-fg">{t('cour_shift_blocked', { codes: codes.join(', ') })}</p>}
            </>
          }
          onConfirm={() =>
            end.mutate(asking.courier.id, {
              onSuccess: () => {
                onDone(t('cour_shift_ended', { name: asking.courier.name }));
                setAsking(null);
              },
            })
          }
          onClose={() => setAsking(null)}
        />
      )}
    </Part>
  );
}
