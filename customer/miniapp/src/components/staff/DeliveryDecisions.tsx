import { useState } from 'react';
import { Bike, TriangleAlert } from 'lucide-react';
import {
  deliveryDecisionLabel,
  deliveryStateLabel,
  deliveryWarnings,
  dispatchErrorText,
  dispatchText,
  failReasonLabel,
  getDeliveryDecisions,
  isCourierAppOff,
  mainDecision,
  useCourierCashAccounts,
  CASH_PERMISSION,
  type CashLimitRefusal,
  type DeliveryDecisionKind,
  type DeliveryRow,
  type StaffOrder,
} from '@rizqim/staff';
import { useDeliveryOfOrder } from '../../hooks/useDeliveryOfOrder';
import { useKeptCash } from '../../hooks/useKeptCash';
import { useStaffText } from '../../hooks/useStaffText';
import { hapticFeedback } from '../../lib/telegram';
import { useAuthStore } from '../../store/authStore';
import { useLanguageStore } from '../../store/languageStore';
import { Button, Card, cx, InlineError, Section, Skeleton } from '../ui';
import { CashLimitDialog } from './CashLimitDialog';
import { CashMarkPill } from './CashMarkPill';
import { DeliveryDecisionDialog } from './DeliveryDecisionDialog';
import { DELIVERY_TEXT } from './deliveryText';
import { Pill } from './Pill';

// Phase 7 (K1): the decisions about the order's delivery for a manager without a computer: the same ones, in the same words,
// as the panel's "Kuryerlar" page. Nothing at all in a store without the courier app.
export function DeliveryDecisions({ order }: { order: Pick<StaffOrder, 'uuid' | 'type' | 'status'> }) {
  const { sees, delivery, permissions } = useDeliveryOfOrder(order);
  return sees ? <Delivery delivery={delivery} permissions={permissions} /> : null;
}

function Delivery({ delivery, permissions }: Pick<ReturnType<typeof useDeliveryOfOrder>, 'delivery' | 'permissions'>) {
  const language = useLanguageStore((state) => state.language);
  const tx = useStaffText(DELIVERY_TEXT);
  const viewerId = useAuthStore((state) => state.user?.id ?? null);
  // The delivery as it was when the button was pressed: its version goes with the decision
  const [chosen, setChosen] = useState<{ kind: DeliveryDecisionKind; row: DeliveryRow } | null>(null);
  const [done, setDone] = useState('');
  // Phase 7 (K2): has the courier paid for the food; and a pickup refused until they do
  const { kept } = useKeptCash();
  const accounts = useCourierCashAccounts({ enabled: kept && permissions.includes(CASH_PERMISSION) }).data;
  const [cashLimit, setCashLimit] = useState<CashLimitRefusal | null>(null);

  if (delivery.data === undefined) {
    if (delivery.isError && isCourierAppOff(delivery.error)) return null;
    return (
      <Section title={tx('section')}>
        {delivery.isError ? (
          <InlineError title={tx('loadError')} message={dispatchErrorText(delivery.error, language)} retrying={delivery.isFetching} onRetry={() => void delivery.refetch()} />
        ) : (
          <div role="status" aria-label={tx('loading')}>
            <Skeleton className="h-28 rounded-card" />
          </div>
        )}
      </Section>
    );
  }

  const row = delivery.data;
  // Said also when the decision ended the delivery and there is nothing more to show
  const said = (
    <p role="status" className={done ? 'text-footnote font-bold text-success-soft-fg' : 'sr-only'}>
      {done}
    </p>
  );
  const dialog = chosen && (
    <DeliveryDecisionDialog
      {...chosen}
      onClose={() => setChosen(null)}
      onDone={(state) => {
        setChosen(null);
        setDone(tx('done', { state: deliveryStateLabel(state, language) }));
      }}
      onCashLimit={(limit) => {
        setChosen(null);
        setCashLimit(limit);
      }}
    />
  );
  if (row === null) {
    return (
      <>
        {said}
        {dialog}
      </>
    );
  }

  // Without courier_cash.manage the couriers' list does not say that the cash is kept; the store has the courier app, so it is
  const decisions = getDeliveryDecisions(row, permissions, viewerId, { cashKept: kept || !permissions.includes(CASH_PERMISSION) });
  const main = mainDecision(row, decisions);
  return (
    <Section title={tx('section')}>
      <Card className="flex flex-col gap-3" data-testid="order-delivery">
        <div className="flex flex-wrap items-center gap-2">
          <Bike aria-hidden="true" className="size-5 shrink-0 text-brand" />
          <span className="min-w-0 flex-1 break-words text-body font-bold text-fg">{row.courier ? tx('courier', { name: row.courier.name ?? '' }) : tx('noCourier')}</span>
          <Pill tone={row.state === 'failed' || row.state === 'canceled' ? 'danger' : row.state === 'released' || row.state === 'offered' ? 'warning' : 'info'}>{deliveryStateLabel(row.state, language)}</Pill>
        </div>
        {row.handover && <p className="text-footnote text-fg-muted">{tx('handover', { name: row.handover.name })}</p>}
        {row.fail && (
          <p className="rounded-control bg-danger-soft px-3 py-2 text-footnote text-danger-soft-fg">
            <span className="font-bold">{failReasonLabel(row.fail.reason, language)}</span>
            {row.fail.note ? `. ${row.fail.note}` : ''}
          </p>
        )}
        <CashMarkPill account={accounts?.find((one) => one.courier.id === row.courier?.id)} delivery={row} />
        {deliveryWarnings(row).map((word) => (
          <p key={word} className="flex items-start gap-2 text-footnote font-bold text-warning-soft-fg">
            <TriangleAlert aria-hidden="true" className="mt-0.5 size-4 shrink-0" />
            {dispatchText(word, language)}
          </p>
        ))}
        {delivery.isError && <p className="text-footnote text-fg-muted">{tx('stale')}</p>}
        {said}
        {decisions.length > 0 && (
          <div role="group" aria-label={tx('actions')} className="flex flex-col gap-2 border-t border-line pt-3">
            {decisions.map((kind) => (
              <Button
                key={kind}
                fullWidth
                variant={kind === 'cancel' ? 'ghost' : kind === main ? 'primary' : 'secondary'}
                className={cx(kind === 'cancel' && 'text-danger')}
                onClick={() => {
                  hapticFeedback('light');
                  setDone('');
                  setChosen({ kind, row });
                }}
              >
                {deliveryDecisionLabel(kind, row, language)}
              </Button>
            ))}
          </div>
        )}
      </Card>
      {dialog}
      {cashLimit && <CashLimitDialog order={{ uuid: row.order_uuid, courier: row.courier as StaffOrder['courier'] }} limit={cashLimit} onClose={() => setCashLimit(null)} onDone={() => setCashLimit(null)} />}
    </Section>
  );
}
