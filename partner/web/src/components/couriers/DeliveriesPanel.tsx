'use client';

import { useId, useState } from 'react';
import { PackageCheck } from 'lucide-react';
import { Button, Card, CardSkeletons, EmptyState, fieldClass, InlineError } from '@rizqim/ui';
import {
  DELIVERY_STATES,
  deliveryStateLabel,
  dispatchErrorText,
  foodToReturn,
  getDeliveryDecisions,
  useCashKept,
  useDeliveryBoard,
  type DeliveryDecisionKind,
  type DeliveryRow,
  type DeliveryState,
} from '@rizqim/staff';
import { useAccess } from '../AuthProvider';
import { useI18n } from '../I18nProvider';
import { useNow } from '../orders/useNow';
import { useBranchScope } from '../shell/BranchScope';
import { useLiveOrders } from '../shell/LiveOrders';
import { DecisionDialog } from './DecisionDialog';
import { DeliveryCard } from './DeliveryCard';
import { Part, StaleNote } from './parts';

// The deliveries of the branch chosen in the top bar, by state, the food nobody has given back first
export function DeliveriesPanel({ permissions, onDone }: { permissions: readonly string[]; onDone: (message: string | null) => void }) {
  const { t, language } = useI18n();
  const selectId = useId();
  const viewerId = useAccess()?.userId ?? null;
  const { branchId, branches } = useBranchScope();
  const { courierPollInterval } = useLiveOrders();
  const now = useNow(60_000);
  const [state, setState] = useState<DeliveryState | null>(null);
  const [asking, setAsking] = useState<{ row: DeliveryRow; kind: DeliveryDecisionKind } | null>(null);
  const board = useDeliveryBoard({ state, branchId }, { refetchInterval: courierPollInterval });

  // Without courier_cash.manage the couriers' list does not say that the cash is kept; the store has the courier app, so it is.
  // ("Lost" itself is a choice of the dialog here)
  const kept = useCashKept();
  const sendAgain = kept === true || !permissions.includes('courier_cash.manage');

  const rows = board.rows ?? [];
  const waiting = rows.filter(foodToReturn);
  const rest = rows.filter((row) => !waiting.includes(row));

  const list = (label: string, some: DeliveryRow[]) => (
    <ul aria-label={label} className="grid grid-cols-1 items-start gap-3 lg:grid-cols-2">
      {some.map((row) => (
        <li key={row.uuid} className="min-w-0">
          <DeliveryCard
            row={row}
            now={now}
            decisions={getDeliveryDecisions(row, permissions, viewerId, { sendAgain })}
            showBranch={branchId === null && branches.length !== 1}
            onDecide={(kind) => {
              onDone(null);
              setAsking({ row, kind });
            }}
          />
        </li>
      ))}
    </ul>
  );

  return (
    <Part
      title={t('cour_del_title')}
      action={
        <div className="flex w-full flex-col gap-1 sm:w-64">
          <label htmlFor={selectId} className="text-footnote font-medium text-fg-muted">
            {t('cour_del_state')}
          </label>
          <select id={selectId} className={`${fieldClass} text-body`} value={state ?? ''} onChange={(event) => setState(DELIVERY_STATES.find((one) => one === event.target.value) ?? null)}>
            <option value="">{t('cour_del_stateAll')}</option>
            {DELIVERY_STATES.map((one) => (
              <option key={one} value={one}>
                {deliveryStateLabel(one, language)}
              </option>
            ))}
          </select>
        </div>
      }
    >
      <StaleNote show={board.stale} />
      {board.heldTruncated && (
        <p role="status" className="rounded-control bg-warning-soft px-3 py-2 text-footnote text-warning-soft-fg">
          {t('cour_del_heldMore')}
        </p>
      )}
      {board.error ? (
        <InlineError title={t('loadErrorTitle')} message={dispatchErrorText(board.error, language)} retryLabel={t('retry')} retrying={board.fetching} onRetry={board.refetch} />
      ) : !board.rows ? (
        <CardSkeletons count={2} lines={4} label={t('loading')} />
      ) : rows.length === 0 ? (
        <Card>
          <EmptyState icon={PackageCheck} title={state === null ? t('cour_del_empty') : t('cour_del_emptyState')} text={state === null ? t('cour_del_emptyText') : undefined} className="py-8" />
        </Card>
      ) : (
        <>
          {waiting.length > 0 && (
            <div className="flex flex-col gap-3 rounded-card border border-line bg-warning-soft p-3">
              <div className="text-warning-soft-fg">
                <h3 className="text-body font-bold">{t('cour_del_heldTitle')}</h3>
                <p className="text-footnote">{t('cour_del_heldText')}</p>
              </div>
              {list(t('cour_del_heldTitle'), waiting)}
            </div>
          )}
          {waiting.length > 0 && rest.length > 0 && <h3 className="text-body font-bold text-fg">{t('cour_del_restTitle')}</h3>}
          {rest.length > 0 && list(waiting.length > 0 ? t('cour_del_restTitle') : t('cour_del_title'), rest)}
        </>
      )}
      {board.hasMore && (
        <Button variant="secondary" className="self-start" loading={board.loadingMore} onClick={board.loadMore}>
          {t('cour_del_more')}
        </Button>
      )}

      {asking && (
        <DecisionDialog
          key={`${asking.row.uuid}:${asking.kind}`}
          row={asking.row}
          kind={asking.kind}
          manageCash={permissions.includes('courier_cash.manage')}
          onClose={() => setAsking(null)}
          onDone={(next) => {
            setAsking(null);
            onDone(t('cour_del_done', { code: asking.row.order_code, state: deliveryStateLabel(next, language) }));
          }}
        />
      )}
    </Part>
  );
}
