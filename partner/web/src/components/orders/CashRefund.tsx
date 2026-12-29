'use client';

import { useState } from 'react';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import { Button, formatMoney } from '@rizqim/ui';
import { boardKeys, unwrap, useStaffApi, type StaffOrderDetail } from '@rizqim/staff';
import { ConfirmDialog } from '../management/ConfirmDialog';
import { useI18n } from '../I18nProvider';

// L wave: the cash of this order is in the store's till, so the store gives it back (`refund_by: store_cash`). With a till it
// is paid there ("Mijozga qaytariladigan pul"); a store without one gives it by hand and records it here, once.
// The generated types do not know these two fields yet; an older server does not send them.
type CashDetail = StaffOrderDetail & { refund_due?: string | null; can_mark_cash_refunded?: boolean };

/** Review LR, E1: what the till still gives back of the money it took for the order ("0.00": all went back); null: no such money. */
export const tillRefundDue = (detail: StaffOrderDetail | null | undefined): string | null =>
  (detail as { till_refund_due?: string | null } | null | undefined)?.till_refund_due ?? null;

/** Review LR, E1: a till took the money, in cash or by card: it goes back on the order's bill, never by a mark here. */
export function TillRefund({ due }: { due: string }) {
  const { t, language } = useI18n();
  if (Number(due) === 0) {
    return (
      <div role="note" className="mt-1 rounded-control bg-success-soft px-3 py-2 text-footnote text-success-soft-fg" data-testid="order-till-refund-done">
        <p className="font-bold">{t('board_refundTillDone')}</p>
      </div>
    );
  }
  return (
    <div role="note" className="mt-1 rounded-control bg-warning-soft px-3 py-2 text-footnote text-warning-soft-fg" data-testid="order-till-refund">
      <p className="font-bold">{t('board_refundTill')}</p>
      <p>{t('board_refundTillLeft', { amount: formatMoney(due, language) })}</p>
    </div>
  );
}

interface Door {
  POST(path: string, init: { params: { path: { uuid: string } } }): Promise<{ data?: unknown; error?: unknown; response: Response }>;
}

export function CashRefund({ detail }: { detail: CashDetail }) {
  const { t, language } = useI18n();
  const api = useStaffApi();
  const queryClient = useQueryClient();
  const [asking, setAsking] = useState(false);
  const mark = useMutation({
    mutationFn: async () => unwrap(await (api.client as unknown as Door).POST('/v1/staff/orders/{uuid}/cash-refunded', { params: { path: { uuid: detail.uuid } } })),
    onSuccess: () => setAsking(false),
    // Refused too (paid at the till meanwhile): the order is shown as it is now
    onSettled: () => void queryClient.invalidateQueries({ queryKey: boardKeys.detail(detail.uuid) }),
  });

  if (detail.refund_returned === true) {
    return (
      <div role="note" className="mt-1 rounded-control bg-success-soft px-3 py-2 text-footnote text-success-soft-fg" data-testid="order-cash-refund-done">
        <p className="font-bold">{t('board_refundCashDone')}</p>
      </div>
    );
  }
  const amount = detail.refund_due ? formatMoney(detail.refund_due, language) : null;

  return (
    <div role="note" className="mt-1 rounded-control bg-warning-soft px-3 py-2 text-footnote text-warning-soft-fg" data-testid="order-cash-refund">
      <p className="font-bold">{amount ? t('board_refundCash', { amount }) : t('board_refundCashNoSum')}</p>
      <p>{t(detail.can_mark_cash_refunded ? 'board_refundCashMarkHint' : 'board_refundCashTillHint')}</p>
      {detail.can_mark_cash_refunded && amount && (
        <Button className="mt-2" onClick={() => setAsking(true)}>
          {t('board_refundCashMark')}
        </Button>
      )}
      {asking && amount && (
        <ConfirmDialog
          title={t('board_refundCashMark')}
          text={t('board_refundCashConfirm', { amount })}
          confirmLabel={t('board_refundCashMark')}
          busy={mark.isPending}
          error={mark.isError ? errorOf(mark.error, t('board_refundCashFailed')) : null}
          onConfirm={() => mark.mutate()}
          onClose={() => setAsking(false)}
        />
      )}
    </div>
  );
}

const errorOf = (error: unknown, fallback: string) => (error instanceof Error && error.message !== '' ? error.message : fallback);
