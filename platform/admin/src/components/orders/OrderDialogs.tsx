'use client';

import { useState, type FormEvent, type ReactNode } from 'react';
import { Button, Dialog, Field, fieldClass, FormError, sumAmounts } from '@rizqim/ui';
import {
  idempotencyKey,
  useCancelOrder,
  useDecideRefund,
  useDecideStoreRefund,
  useFixStatus,
  useMarkStoreRefunded,
  useMessageOrder,
  useRequestRefund,
  useSettleEarlier,
  useUpdateSla,
  type OrderCard,
  type OwedRefund,
  type RefundKind,
  type RefundRequest,
  type SlaSettings,
} from '@/lib/api/orders';
import { ApiError } from '@/lib/api/client';
import { errorText, fieldError } from '@/lib/errors';
import { useT } from '../I18nProvider';
import { exactMoney, parseAmountInput, orderStatusLabel, refundAmount } from './ordersModel';
import { providerName, type StoreRefundAction } from './StoreRefundReviewSection';

// The action dialogs of Buyurtmalar. Each asks for a reason (3–500 characters, it goes into the audit log); the step-up
// (a fresh 2FA code) is asked by the shell when the backend wants it. Money dialogs send one Idempotency-Key per dialog.

const reasonOk = (reason: string) => reason.trim().length >= 3;

function ReasonForm({
  title,
  text,
  submitLabel,
  dismissLabel,
  tone = 'primary',
  busy,
  error,
  reasonError,
  canSubmit = true,
  onSubmit,
  onClose,
  children,
}: {
  title: string;
  text?: ReactNode;
  submitLabel: string;
  // The way out; "Bekor qilish" would read as the action itself in a dialog that cancels something
  dismissLabel?: string;
  tone?: 'primary' | 'danger';
  busy: boolean;
  error: string | null;
  reasonError?: string;
  canSubmit?: boolean;
  onSubmit: (reason: string) => void;
  onClose: () => void;
  children?: ReactNode;
}) {
  const t = useT();
  const [reason, setReason] = useState('');
  const submit = (event: FormEvent) => {
    event.preventDefault();
    if (!busy && canSubmit && reasonOk(reason)) onSubmit(reason.trim());
  };
  return (
    <Dialog open title={title} description={text} busy={busy} closeLabel={t('close')} onClose={onClose}>
      <form onSubmit={submit} className="flex flex-col gap-4">
        {children}
        <Field label={t('orders_reason')} hint={t('orders_reasonHint')} error={reasonError}>
          {(control) => <textarea {...control} required minLength={3} maxLength={500} rows={2} className={fieldClass} value={reason} onChange={(event) => setReason(event.target.value)} />}
        </Field>
        <FormError message={error} />
        <div className="flex gap-2 [&>*]:flex-1">
          <Button variant="secondary" onClick={onClose} disabled={busy}>
            {dismissLabel ?? t('cancel')}
          </Button>
          <Button type="submit" variant={tone} loading={busy} disabled={!canSubmit || !reasonOk(reason)}>
            {submitLabel}
          </Button>
        </div>
      </form>
    </Dialog>
  );
}

export function CancelDialog({ order, onDone, onClose }: { order: OrderCard; onDone: (message: string) => void; onClose: () => void }) {
  const t = useT();
  const cancel = useCancelOrder();
  const [cancelReason, setCancelReason] = useState(order.actions.cancel_reasons[0]?.value ?? '');
  const [note, setNote] = useState('');
  return (
    <ReasonForm
      title={t('orders_cancelTitle')}
      text={t('orders_cancelText')}
      submitLabel={t('orders_cancelConfirm')}
      dismissLabel={t('keepAsIs')}
      tone="danger"
      busy={cancel.isPending}
      error={cancel.error ? errorText(cancel.error, t) : null}
      reasonError={fieldError(cancel.error, 'reason')}
      canSubmit={cancelReason !== ''}
      onClose={onClose}
      onSubmit={(reason) =>
        cancel.mutate({ uuid: order.uuid, cancel_reason: cancelReason, note: note.trim() || undefined, reason }, { onSuccess: () => onDone(t('orders_cancelDone')) })
      }
    >
      <Field label={t('orders_cancelReason')} error={fieldError(cancel.error, 'cancel_reason')}>
        {(control) => (
          <select {...control} data-autofocus className={fieldClass} value={cancelReason} onChange={(event) => setCancelReason(event.target.value)}>
            {order.actions.cancel_reasons.map((option) => (
              <option key={option.value} value={option.value}>
                {option.label}
              </option>
            ))}
          </select>
        )}
      </Field>
      <Field label={t('orders_cancelNote')}>
        {(control) => <input {...control} type="text" maxLength={500} className={fieldClass} value={note} onChange={(event) => setNote(event.target.value)} />}
      </Field>
    </ReasonForm>
  );
}

export function StatusDialog({ order, onDone, onClose }: { order: OrderCard; onDone: (message: string) => void; onClose: () => void }) {
  const t = useT();
  const fix = useFixStatus();
  const [status, setStatus] = useState(order.actions.transitions[0]?.status ?? '');
  return (
    <ReasonForm
      title={t('orders_statusTitle')}
      text={t('orders_statusText')}
      submitLabel={t('save')}
      busy={fix.isPending}
      error={fix.error ? errorText(fix.error, t) : null}
      reasonError={fieldError(fix.error, 'reason')}
      canSubmit={status !== ''}
      onClose={onClose}
      onSubmit={(reason) => fix.mutate({ uuid: order.uuid, status, reason }, { onSuccess: () => onDone(t('orders_statusDone')) })}
    >
      {order.actions.transitions.length === 0 ? (
        <p className="text-footnote text-fg-muted">{t('orders_statusNone')}</p>
      ) : (
        <Field label={t('orders_statusNew')}>
          {(control) => (
            <select {...control} data-autofocus className={fieldClass} value={status} onChange={(event) => setStatus(event.target.value)}>
              {order.actions.transitions.map((option) => (
                <option key={option.status} value={option.status}>
                  {orderStatusLabel(option.status, option.label, order.type, t)}
                </option>
              ))}
            </select>
          )}
        </Field>
      )}
    </ReasonForm>
  );
}

export function MessageDialog({ order, to, onDone, onClose }: { order: OrderCard; to: 'store' | 'customer'; onDone: (message: string) => void; onClose: () => void }) {
  const t = useT();
  const message = useMessageOrder();
  const [text, setText] = useState('');
  return (
    <ReasonForm
      title={to === 'store' ? t('orders_messageTitleStore') : t('orders_messageTitleCustomer')}
      text={to === 'store' ? t('orders_messageStoreText') : t('orders_messageCustomerText')}
      submitLabel={t('orders_messageSend')}
      busy={message.isPending}
      error={message.error ? errorText(message.error, t) : null}
      reasonError={fieldError(message.error, 'reason')}
      canSubmit={text.trim() !== ''}
      onClose={onClose}
      onSubmit={(reason) => message.mutate({ uuid: order.uuid, to, text: text.trim(), reason }, { onSuccess: () => onDone(t('orders_messageSent')) })}
    >
      <Field label={t('orders_messageText')} error={fieldError(message.error, 'text')}>
        {(control) => <textarea {...control} data-autofocus required maxLength={1000} rows={4} className={fieldClass} value={text} onChange={(event) => setText(event.target.value)} />}
      </Field>
    </ReasonForm>
  );
}

// A part of a delivered order with a delivery fee says what it is for: RIZQIM's commission is taken from the food alone.
// Opened with everything that is left, as it always was; no choice when only one of the two is left
export function RefundRequestDialog({ order, onDone, onClose }: { order: OrderCard; onDone: (message: string) => void; onClose: () => void }) {
  const t = useT();
  const request = useRequestRefund();
  const [key] = useState(idempotencyKey);
  const { refundable, goods_refundable: goods = refundable, delivery_fee_refundable: fee = '0' } = order.refunds;
  const most = { all: refundable, goods, delivery_fee: fee };
  const choice = Number(fee) > 0 && Number(goods) > 0;
  const [chosen, setChosen] = useState<'all' | RefundKind>('all');
  const [amount, setAmount] = useState(String(Number(refundable)));
  const parsed = parseAmountInput(amount);
  const tooMuch = parsed !== null && Number(parsed) > Number(most[chosen]);
  const amountError = amount !== '' && (parsed === null || tooMuch) ? t('orders_refundAmountInvalid', { amount: exactMoney(most[chosen]) }) : fieldError(request.error, 'amount');
  const kind: RefundKind | undefined = choice ? (chosen === 'delivery_fee' ? 'delivery_fee' : 'goods') : Number(fee) > 0 ? 'delivery_fee' : undefined;
  return (
    <ReasonForm
      title={t('orders_refundTitle')}
      text={t('orders_refundText', { amount: exactMoney(order.refunds.refundable) })}
      submitLabel={t('orders_refundSend')}
      busy={request.isPending}
      error={request.error ? errorText(request.error, t) : null}
      reasonError={fieldError(request.error, 'reason')}
      canSubmit={parsed !== null && !tooMuch}
      onClose={onClose}
      onSubmit={(reason) => parsed && request.mutate({ uuid: order.uuid, amount: parsed, kind, reason, key }, { onSuccess: () => onDone(t('orders_refundSent')) })}
    >
      {choice && (
        <Field label={t('orders_refundFor')} error={fieldError(request.error, 'kind')}>
          {(control) => (
            <select
              {...control}
              data-autofocus
              className={fieldClass}
              value={chosen}
              onChange={(event) => {
                const next = event.target.value as typeof chosen;
                setChosen(next);
                setAmount(String(Number(most[next])));
              }}
            >
              {(['all', 'goods', 'delivery_fee'] as const).map((value) => (
                <option key={value} value={value}>
                  {t(`orders_refundFor_${value}`)}
                </option>
              ))}
            </select>
          )}
        </Field>
      )}
      <Field label={t('orders_refundAmount')} error={amountError} hint={choice && chosen === 'all' ? t('orders_refundPartHint') : undefined}>
        {(control) => (
          <input
            {...control}
            data-autofocus={choice ? undefined : true}
            type="text"
            inputMode="decimal"
            className={fieldClass}
            readOnly={choice && chosen === 'all'}
            value={amount}
            onChange={(event) => setAmount(event.target.value)}
          />
        )}
      </Field>
    </ReasonForm>
  );
}

export function DecideRefundDialog({
  orderUuid,
  request,
  decision,
  onDone,
  onClose,
}: {
  orderUuid?: string;
  request: RefundRequest;
  decision: 'approve' | 'reject';
  onDone: (message: string) => void;
  onClose: () => void;
}) {
  const t = useT();
  const decide = useDecideRefund();
  const [key] = useState(idempotencyKey);
  const amount = refundAmount(request, t);
  return (
    <ReasonForm
      title={decision === 'approve' ? t('orders_approveTitle') : t('orders_rejectTitle')}
      text={decision === 'approve' ? t('orders_approveText', { amount }) : t('orders_rejectText', { amount })}
      submitLabel={decision === 'approve' ? t('orders_approve') : t('orders_reject')}
      tone={decision === 'approve' ? 'primary' : 'danger'}
      busy={decide.isPending}
      error={decide.error ? errorText(decide.error, t) : null}
      reasonError={fieldError(decide.error, 'reason')}
      onClose={onClose}
      onSubmit={(reason) =>
        decide.mutate(
          { id: request.id, decision, reason, key, uuid: orderUuid },
          { onSuccess: () => onDone(decision === 'approve' ? t('orders_approved') : t('orders_rejected')) },
        )
      }
    />
  );
}

// Wave P: approve (a proposal, or a second member's confirmation) or dismiss a refund the store made from its own cashbox.
// The backend decides which approval it is; the notice follows the card it answers.
const STORE_REFUND_DIALOG = {
  propose: { title: 'orders_storeRefundProposeTitle', text: 'orders_storeRefundProposeText', paylovText: 'orders_storeRefundProposeTextPaylov', submit: 'orders_storeRefundProposeSubmit', decision: 'approve', tone: 'primary' },
  confirm: { title: 'orders_storeRefundConfirmTitle', text: 'orders_storeRefundConfirmText', paylovText: 'orders_storeRefundConfirmTextPaylov', submit: 'orders_storeRefundConfirm', decision: 'approve', tone: 'primary' },
  dismiss: { title: 'orders_storeRefundDismissTitle', text: 'orders_storeRefundDismissText', submit: 'orders_storeRefundDismiss', decision: 'dismiss', tone: 'danger' },
} as const;

export function StoreRefundReviewDialog({ order, action, onDone, onClose }: { order: OrderCard; action: StoreRefundAction; onDone: (message: string) => void; onClose: () => void }) {
  const t = useT();
  const decide = useDecideStoreRefund();
  const [key] = useState(idempotencyKey);
  const copy = STORE_REFUND_DIALOG[action];
  // Review: Paylov confirmed the money went back itself; its texts ask only about RIZQIM's commission
  const paylov = order.store_refund_review?.provider === 'paylov';
  const amount = exactMoney(order.store_refund_reviews.filter((review) => review.status === 'pending').reduce((sum, review) => sum + Number(review.amount), 0) || order.store_refund_review?.amount);
  const code = decide.error instanceof ApiError ? decide.error.code : '';
  const error = !decide.error ? null : code === 'four_eyes' ? t('orders_storeRefundFourEyes') : code === 'no_store_refund_review' ? t('orders_storeRefundGone') : errorText(decide.error, t);
  return (
    <ReasonForm
      title={t(copy.title)}
      text={t(paylov && 'paylovText' in copy ? copy.paylovText : copy.text, { amount, provider: providerName(order.store_refund_review?.provider ?? null) })}
      submitLabel={t(copy.submit)}
      tone={copy.tone}
      busy={decide.isPending}
      error={error}
      reasonError={fieldError(decide.error, 'reason')}
      onClose={onClose}
      onSubmit={(reason) =>
        decide.mutate(
          { uuid: order.uuid, decision: copy.decision, reason, key },
          {
            onSuccess: (card) => {
              const status = card.store_refund_review?.status;
              onDone(t(status === 'approved' ? 'orders_storeRefundDoneApproved' : status === 'dismissed' ? 'orders_storeRefundDoneDismissed' : 'orders_storeRefundProposed'));
            },
          },
        )
      }
    />
  );
}

const MARK_WORDS = {
  store_own_account: { title: 'orders_markStoreRefunded', text: 'orders_markStoreRefundedText', done: 'orders_markStoreRefundedDone' },
  store_cash: { title: 'orders_markStoreRefunded', text: 'orders_markCashRefundedText', done: 'orders_markStoreRefundedDone' },
  rizqim: { title: 'orders_markRizqimRefunded', text: 'orders_markRizqimRefundedText', done: 'orders_markRizqimRefundedDone' },
} as const;

// Review 5: the money was given back by hand (by the store, or by RIZQIM from its cabinet); Click / Uzum / Paynet never confirm a refund to RIZQIM
export function MarkStoreRefundedDialog({ order, onDone, onClose }: { order: OrderCard; onDone: (message: string) => void; onClose: () => void }) {
  const t = useT();
  const mark = useMarkStoreRefunded();
  const [key] = useState(idempotencyKey);
  // No `refund_by`: RIZQIM collected the money and gives it back itself
  const words = MARK_WORDS[order.refund_by ?? 'rizqim'];
  return (
    <ReasonForm
      title={t(words.title)}
      text={t(words.text)}
      submitLabel={t('orders_markStoreRefundedSubmit')}
      busy={mark.isPending}
      error={mark.error ? errorText(mark.error, t) : null}
      reasonError={fieldError(mark.error, 'reason')}
      onClose={onClose}
      onSubmit={(reason) => mark.mutate({ uuid: order.uuid, reason, key }, { onSuccess: () => onDone(t(words.done)) })}
    />
  );
}

// L review, D4: refunds given back before RIZQIM could write them down. No customer is told
export function SettledEarlierDialog({ orders, onDone, onClose }: { orders: OwedRefund[]; onDone: (message: string) => void; onClose: () => void }) {
  const t = useT();
  const settle = useSettleEarlier();
  const [key] = useState(idempotencyKey);
  // What the member saw when the dialog opened, also when the list refetches behind it
  const [seen] = useState(() => orders.map(({ uuid, amount }) => ({ uuid, amount })));
  return (
    <ReasonForm
      title={t('orders_settleEarlierTitle', { count: seen.length })}
      text={t('orders_settleEarlierText', { amount: exactMoney(sumAmounts(seen.map((order) => order.amount))) })}
      submitLabel={t('orders_markStoreRefundedSubmit')}
      busy={settle.isPending}
      error={settle.error ? errorText(settle.error, t) : null}
      reasonError={fieldError(settle.error, 'reason')}
      onClose={onClose}
      onSubmit={(reason) => settle.mutate({ orders: seen, reason, key }, { onSuccess: (answer) => onDone(answer.message) })}
    />
  );
}

export function SlaSettingsDialog({ settings, onDone, onClose }: { settings: SlaSettings; onDone: (message: string) => void; onClose: () => void }) {
  const t = useT();
  const update = useUpdateSla();
  const [values, setValues] = useState({ accept: String(settings.limits.accept), prepare: String(settings.limits.prepare), deliver: String(settings.limits.deliver) });
  const stages = [
    { key: 'accept', label: t('orders_slaAccept'), hint: t('orders_slaAcceptHint') },
    { key: 'prepare', label: t('orders_slaPrepare'), hint: t('orders_slaPrepareHint') },
    { key: 'deliver', label: t('orders_slaDeliver'), hint: t('orders_slaDeliverHint') },
  ] as const;
  const valid = stages.every(({ key }) => {
    const value = Number(values[key]);
    const [min, max] = settings.bounds[key];
    return Number.isInteger(value) && value >= min && value <= max;
  });
  return (
    <ReasonForm
      title={t('orders_slaSettings')}
      text={t('orders_slaSettingsText')}
      submitLabel={t('save')}
      busy={update.isPending}
      error={update.error ? errorText(update.error, t) : null}
      reasonError={fieldError(update.error, 'reason')}
      canSubmit={valid}
      onClose={onClose}
      onSubmit={(reason) =>
        update.mutate({ accept: Number(values.accept), prepare: Number(values.prepare), deliver: Number(values.deliver), reason }, { onSuccess: () => onDone(t('orders_slaSaved')) })
      }
    >
      {stages.map(({ key, label, hint }, index) => (
        <Field key={key} label={label} hint={`${hint} · ${t('orders_slaBounds', { min: settings.bounds[key][0], max: settings.bounds[key][1] })}`} error={fieldError(update.error, key)}>
          {(control) => (
            <input
              {...control}
              {...(index === 0 ? { 'data-autofocus': true } : {})}
              type="number"
              inputMode="numeric"
              min={settings.bounds[key][0]}
              max={settings.bounds[key][1]}
              className={fieldClass}
              value={values[key]}
              onChange={(event) => setValues((previous) => ({ ...previous, [key]: event.target.value }))}
            />
          )}
        </Field>
      ))}
    </ReasonForm>
  );
}
