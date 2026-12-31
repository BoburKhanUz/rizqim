import { useId, useMemo, useState, type FormEvent, type ReactNode } from 'react';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import { ChevronDown, ReceiptText } from 'lucide-react';
import { useLocation } from 'react-router-dom';
import { ShopButton, choiceClasses, softFieldClass } from '../../components/look';
import { FOCUS } from '../../components/look/classes';
import { keepFocus } from '../signin/keepFocus';
import { cx, InlineError, PageHeader, Skeleton } from '../../components/ui';
import { mergeOrders, useOrderHistory, useOrders } from '../../hooks/useOrders';
import { profileTexts } from '../../i18n/extra/profile';
import { getApiErrorMessage } from '../../lib/apiError';
import { showAlert, showConfirm } from '../../lib/dialogs';
import { formatDate, formatDateTime, formatMoney, formatOrderCode } from '../../lib/format';
import { hapticFeedback } from '../../lib/telegram';
import { selectionChanged } from '../../lib/twa';
import { useOffline } from '../../platform/hooks';
import api from '../../services/api';
import { useLanguageStore, type TranslationKey } from '../../store/languageStore';
import type { ApiResponse, Complaint, ComplaintType, NewComplaint, Order } from '../../types';
import { storeNameOf } from '../orders/orderView';
import { ComplaintStatusBadge } from './ComplaintStatusBadge';
import { COMPLAINTS_KEY, useComplaints } from './useComplaints';

const COMPLAINT_TYPES: readonly ComplaintType[] = ['WRONG_ITEM', 'ORDER_NOT_RECEIVED', 'QUALITY_ISSUE', 'COURIER_ISSUE', 'PAYMENT_ISSUE', 'OTHER'];

// The order the customer came from ("Shikoyat qilish" on an order passes it as router state)
function getOrderIdFromState(state: unknown): string | undefined {
  if (typeof state === 'object' && state !== null && 'orderId' in state) {
    const orderId = state.orderId;
    if (typeof orderId === 'number' || typeof orderId === 'string') return orderId.toString();
  }
  return undefined;
}

const nameOf = (order: Order) => [storeNameOf(order), formatOrderCode(order)].filter(Boolean).join(', ');

/** The order the complaint is about: a card with the phone's own list of orders under it. */
function OrderPicker({ orders, value, onChange }: { orders: Order[]; value: string; onChange: (id: string) => void }) {
  const { t, language } = useLanguageStore();
  const picked = orders.find((order) => String(order.id) === value);
  return (
    <div className="relative flex min-h-[76px] items-center gap-3.5 rounded-[20px] bg-soft p-3 has-focus-visible:outline-2 has-focus-visible:outline-brand">
      <span aria-hidden="true" className="flex size-13 shrink-0 items-center justify-center rounded-field bg-surface">
        <ReceiptText className="size-6" />
      </span>
      <span aria-hidden="true" className="min-w-0 flex-1">
        <span className="block text-item font-bold break-words">{picked ? nameOf(picked) : t('complaintOrderPlaceholder')}</span>
        {picked && (
          <span className="block text-note text-fg-muted">
            {formatDate(picked.created_at, language)}, <span className="whitespace-nowrap">{formatMoney(picked.total_price, language)}</span>
          </span>
        )}
      </span>
      <ChevronDown aria-hidden="true" className="size-5 shrink-0" />
      <select aria-label={t('complaintOrder')} value={picked ? value : ''} onChange={(event) => onChange(event.target.value)} className="absolute inset-0 size-full cursor-pointer text-item opacity-0">
        <option value="">{t('complaintOrderPlaceholder')}</option>
        {orders.map((order) => (
          <option key={order.id} value={order.id}>
            {nameOf(order)} ({formatMoney(order.total_price, language)})
          </option>
        ))}
      </select>
    </div>
  );
}

const Answer = ({ from, children }: { from: string; children: ReactNode }) => (
  <p className="text-note break-words whitespace-pre-line select-text">
    <b>{from}:</b> <span>{children}</span>
  </p>
);

function EarlierComplaint({ complaint }: { complaint: Complaint }) {
  const { t, language } = useLanguageStore();
  const queryClient = useQueryClient();
  const { offline } = useOffline();
  const support = complaint.replies ?? [];
  const answered = Boolean(complaint.reply || complaint.resolution_comment) || support.length > 0;

  const escalate = useMutation({
    mutationFn: async () => (await api.post<ApiResponse<Complaint>>(`/complaints/${complaint.id}/escalate`)).data,
    onSuccess: () => {
      hapticFeedback('success');
      void queryClient.invalidateQueries({ queryKey: COMPLAINTS_KEY });
      void showAlert(t('complaintEscalated'));
    },
    onError: (err) => {
      hapticFeedback('rigid');
      void showAlert(getApiErrorMessage(err) || t('genericError'));
    },
  });

  return (
    <li className="flex flex-col gap-1.5 py-4">
      <div className="flex flex-wrap items-start justify-between gap-x-3 gap-y-1">
        <strong className="min-w-0 text-body font-bold break-words">
          {t(`complaintType_${complaint.type}` as TranslationKey)}, <span className="whitespace-nowrap select-text">{complaint.order?.short_code ? formatOrderCode(complaint.order) : `#${complaint.order_id}`}</span>
        </strong>
        <ComplaintStatusBadge status={complaint.status} />
      </div>
      <p className="text-footnote text-fg-muted">{formatDateTime(complaint.created_at, language)}</p>
      <p className="text-note break-words text-fg-muted select-text">{complaint.description}</p>
      {complaint.reply && <Answer from={t('complaintReplyBy')}>{complaint.reply}</Answer>}
      {/* What RIZQIM's support answered, and how it closed the complaint */}
      {support.map((entry) => (
        <Answer key={entry.id} from={t('complaintReplyRizqim')}>{entry.body}</Answer>
      ))}
      {complaint.resolution_comment && <Answer from={t('complaintResolution')}>{complaint.resolution_comment}</Answer>}
      {!answered && complaint.status !== 'closed' && <p className="text-note text-fg-muted">{t('complaintWaiting')}</p>}

      {/* An answered complaint may be taken to a moderator */}
      {complaint.status === 'owner_replied' && (
        <ShopButton
          kind="soft"
          size="sm"
          className="mt-1.5 self-start"
          disabled={offline || escalate.isPending}
          onClick={() => void showConfirm(t('complaintEscalateAsk'), { confirmText: t('complaintEscalate'), careful: true }).then((yes) => yes && escalate.mutate())}
        >
          {t('complaintEscalate')}
        </ShopButton>
      )}
    </li>
  );
}

export function CustomerComplaints() {
  const location = useLocation();
  const { t } = useLanguageStore();
  const tx = profileTexts.use();
  const queryClient = useQueryClient();
  const { offline } = useOffline();
  const typeId = useId();
  const textId = useId();
  const [orderId, setOrderId] = useState(() => getOrderIdFromState(location.state) || new URLSearchParams(location.search).get('orderId') || '');
  const [type, setType] = useState<ComplaintType>('QUALITY_ISSUE');
  const [description, setDescription] = useState('');

  const { data: complaints = [], isLoading, isError, refetch, isRefetching } = useComplaints();
  // The open orders and the newest finished ones
  const { data: active } = useOrders();
  const { orders: finished } = useOrderHistory('customer');
  const orders = useMemo(() => mergeOrders(active?.orders ?? [], finished), [active, finished]);

  const send = useMutation({
    mutationFn: async (payload: NewComplaint) => (await api.post<ApiResponse<Complaint>>('/complaints', payload)).data,
    onSuccess: () => {
      hapticFeedback('success');
      setDescription('');
      setOrderId('');
      void queryClient.invalidateQueries({ queryKey: COMPLAINTS_KEY });
      void showAlert(t('complaintSent'));
    },
    onError: (err) => {
      hapticFeedback('rigid');
      void showAlert(getApiErrorMessage(err) || t('genericError'));
    },
  });

  const submit = (event: FormEvent) => {
    event.preventDefault();
    if (!orderId) return void showAlert(t('complaintPickOrder'));
    if (!description.trim()) return void showAlert(t('complaintEnterText'));
    send.mutate({ order_id: parseInt(orderId), type, description: description.trim() });
  };

  return (
    <div className="px-5 pb-4 animate-fade-in">
      <PageHeader title={t('complaintSend')} back />

      <form onSubmit={submit} className="mt-1 flex flex-col">
        <OrderPicker orders={orders} value={orderId} onChange={setOrderId} />

        <h2 id={typeId} className="mt-5 text-[17px]/6 font-bold">
          {tx('whatHappened')}
        </h2>
        <div role="radiogroup" aria-labelledby={typeId} className="mt-2 grid grid-cols-2 gap-2.5">
          {COMPLAINT_TYPES.map((value) => (
            <button
              key={value}
              type="button"
              role="radio"
              aria-checked={type === value}
              onClick={() => {
                selectionChanged();
                setType(value);
              }}
              className={cx('min-h-12 min-w-0 rounded-[15px] px-2 py-1.5 text-note font-bold break-words hyphens-auto', FOCUS, choiceClasses(type === value))}
            >
              {t(`complaintType_${value}` as TranslationKey)}
            </button>
          ))}
        </div>

        <label htmlFor={textId} className="mt-5 text-[17px]/6 font-bold">
          {tx('describe')}
        </label>
        <textarea
          id={textId}
          value={description}
          onChange={(event) => setDescription(event.target.value)}
          placeholder={tx('describeHint')}
          className={cx(softFieldClass, 'mt-2 h-28 resize-none scroll-mb-24')}
        />

        {/* Right under the field; where the keyboard or the tabs would cover it, it stands above them */}
        <div className="sticky low:static bottom-[calc(var(--rz-keyboard,0px)+var(--rz-dock-height,0px))] bg-page pt-4 pb-3">
          <ShopButton kind="main" type="submit" fullWidth loading={send.isPending} disabled={offline} onMouseDown={keepFocus}>
            {t('complaintSubmit')}
          </ShopButton>
        </div>
      </form>

      <section aria-label={tx('earlier')} className="mt-2 border-t border-line pt-4">
        <h2 className="text-[17px]/6 font-bold">{tx('earlier')}</h2>
        {isLoading ? (
          <Skeleton className="mt-3 h-20 rounded-field" />
        ) : isError && complaints.length === 0 ? (
          <InlineError retrying={isRefetching} onRetry={() => void refetch()} />
        ) : complaints.length === 0 ? (
          <p className="mt-1.5 text-note text-fg-muted">
            {t('complaintsEmptyTitle')}. {t('complaintsEmptyCustomer')}
          </p>
        ) : (
          <ul className="flex flex-col divide-y divide-line">
            {complaints.map((complaint) => (
              <EarlierComplaint key={complaint.id} complaint={complaint} />
            ))}
          </ul>
        )}
      </section>
    </div>
  );
}
