import { useState } from 'react';
import { CASH_PERMISSION, cashStandingText, cashText, mayBeCharged, mayBeNonCash, type StaffOrder } from '@rizqim/staff';
import { useStaffCash } from '../../hooks/useKeptCash';
import { useStaffText } from '../../hooks/useStaffText';
import { formatOrderCode } from '../../lib/format';
import { useAuthStore } from '../../store/authStore';
import { useLanguageStore } from '../../store/languageStore';
import { Button, Card, Section } from '../ui';
import { CashMoveDialog } from './CashMoveDialog';
import { CASH_TEXT } from './cashWords';

// Phase 7 (K2): what can still be said about the courier's cash of a finished order: the customer of a cash order had paid by
// a transfer, or the food of a cancelled order that was paid online was lost. Nothing where the server keeps no cash.
export function OrderCourierCash({ order }: { order: Pick<StaffOrder, 'uuid' | 'short_code' | 'status' | 'type' | 'payment_method' | 'courier' | 'total_price'> }) {
  const language = useLanguageStore((state) => state.language);
  const tx = useStaffText(CASH_TEXT);
  const kind = mayBeNonCash(order) ? 'non_cash' : mayBeCharged(order) ? 'charge' : null;
  const { kept, permissions } = useStaffCash(kind !== null);
  const viewerId = useAuthStore((state) => state.user?.id ?? null);
  const [open, setOpen] = useState(false);
  const [done, setDone] = useState('');
  if (!kind || !kept || !order.courier || order.courier.id === viewerId || !permissions.includes(CASH_PERMISSION)) return null;
  const code = formatOrderCode(order);
  return (
    <Section title={tx('title')}>
      <Card className="flex flex-col gap-3" data-testid="order-courier-cash">
        <p role="status" className={done ? 'text-footnote font-bold text-success-soft-fg' : 'sr-only'}>
          {done}
        </p>
        {!done && (
          <Button variant="secondary" fullWidth onClick={() => setOpen(true)}>
            {cashText(kind, language)}
          </Button>
        )}
      </Card>
      {open && (
        <CashMoveDialog
          kind={kind}
          courier={{ id: order.courier.id, name: order.courier.name ?? '' }}
          order={{ uuid: order.uuid, code, total: String(order.total_price) }}
          onClose={() => setOpen(false)}
          onDone={({ balance, move }) => {
            setOpen(false);
            // An unanswered charge about something else was settled: this order's is still to be made
            if (move.kind === 'charge' && move.orderUuid !== order.uuid) return;
            const owes = Number(balance) > 0;
            setDone(tx('done', { standing: owes ? cashStandingText({ kind: 'owes', amount: balance }, language) : '' }).trim());
          }}
        />
      )}
    </Section>
  );
}
