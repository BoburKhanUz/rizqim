import { useId, useState } from 'react';
import { Calculator, CookingPot, Lock, Plus } from 'lucide-react';
import {
  formatQuantity,
  formatQuantityNumber,
  groupBatches,
  hasOtherPot,
  lastYieldOf,
  unitLabel,
  useAdjustBatch,
  useBatches,
  useBranchVariants,
  useFinishBatch,
  useOpenBatch,
  type Batch,
  type BatchGroup,
  type LastYield,
  type Localized,
  type MenuUnit,
} from '@rizqim/staff';
import { useLanguageStore } from '../../store/languageStore';
import { useRealtimeStore } from '../../store/realtimeStore';
import { hapticFeedback } from '../../lib/telegram';
import { notificationOccurred } from '../../lib/twa';
import { showAlert, showConfirm } from '../../lib/dialogs';
import { getApiErrorMessage, getApiFieldError, getApiFieldErrors, logApiError } from '../../lib/apiError';
import { formatTime } from '../../lib/format';
import { getPollInterval, POLL_INTERVAL_MS, pollingQueryOptions } from '../../lib/polling';
import { useMainButton } from '../../hooks/useMainButton';
import { useStaffText } from '../../hooks/useStaffText';
import { Button, Card, CardSkeletons, Dialog, EmptyState, Field, InlineError, cx, fieldClass } from '../ui';

const TEXT = {
  open: { uz: 'Yangi qozon ochish', ru: 'Открыть новый котёл' },
  openTitle: { uz: 'Yangi qozon', ru: 'Новый котёл' },
  openAction: { uz: 'Qozonni ochish', ru: 'Открыть котёл' },
  product: { uz: 'Taom', ru: 'Блюдо' },
  chooseProduct: { uz: 'Taomni tanlang', ru: 'Выберите блюдо' },
  variant: { uz: 'Turi', ru: 'Вариант' },
  allVariants: { uz: 'Hamma turlari', ru: 'Все варианты' },
  quantity: { uz: 'Taxminan nechta porsiya chiqadi', ru: 'Сколько примерно выйдет порций' },
  quantityHint: { uz: 'Masalan: 40 yoki 12,5', ru: 'Например: 40 или 12,5' },
  lastPot: { uz: 'Oldingi qozondan {{n}} porsiya chiqqan', ru: 'Из прошлого котла вышло порций: {{n}}' },
  lastPotMeasured: { uz: 'Oldingi qozondan {{n}} chiqqan', ru: 'Из прошлого котла вышло {{n}}' },
  label: { uz: 'Izoh (ixtiyoriy)', ru: 'Заметка (необязательно)' },
  labelHint: { uz: 'Masalan: Tushlik qozoni', ru: 'Например: обеденный котёл' },
  left: { uz: 'Qoldi', ru: 'Осталось' },
  of: { uz: '{{left}} / {{total}} {{unit}}', ru: '{{left}} / {{total}} {{unit}}' },
  guessSold: { uz: "Taxmindagi son sotildi. Qozon bo'shasa, Tugadi ni bosing", ru: 'Примерное число продано. Когда котёл опустеет, нажмите «Закончился»' },
  startedAt: { uz: 'Ochilgan: {{time}}', ru: 'Открыт: {{time}}' },
  count: { uz: 'Sanash', ru: 'Пересчитать' },
  finish: { uz: 'Tugadi', ru: 'Закончился' },
  finishTitle: { uz: "Qozon bo'shadimi?", ru: 'Котёл пуст?' },
  finishAsk: { uz: '"{{name}}" sotuvdan olinadi.', ru: '«{{name}}» уйдёт из продажи.' },
  finishAskNext: { uz: '"{{name}}" keyingi qozondan sotiladi.', ru: '«{{name}}» будет продаваться из следующего котла.' },
  adjustTitle: { uz: '{{name}}: qoldiq', ru: '{{name}}: остаток' },
  setAmount: { uz: 'Hozirgi qoldiq', ru: 'Текущий остаток' },
  save: { uz: 'Saqlash', ru: 'Сохранить' },
  cancel: { uz: 'Bekor qilish', ru: 'Отмена' },
  empty: { uz: "Ochiq qozon yo'q", ru: 'Открытых котлов нет' },
  emptyText: { uz: "Osh yoki boshqa qozon bo'yicha taom tayyorlansa, shu yerdan oching.", ru: 'Когда готовится блюдо котлами, откройте котёл здесь.' },
  loading: { uz: 'Qozonlar yuklanmoqda', ru: 'Загрузка котлов' },
  failed: { uz: "Qozon bilan amalni bajarib bo'lmadi", ru: 'Не удалось выполнить действие с котлом' },
  invalidQuantity: { uz: 'Miqdorni raqam bilan kiriting', ru: 'Введите количество числом' },
} satisfies Record<string, Localized>;

// "12,5" or "12.5" -> 12.5; null when it is not a positive number
function parseQuantity(text: string): number | null {
  const value = Number(text.trim().replace(',', '.'));
  return Number.isFinite(value) && value > 0 ? value : null;
}

function batchName(batch: Batch): string {
  return batch.variant_name ? `${batch.product_name} (${batch.variant_name})` : batch.product_name;
}

function AdjustDialog({ batch, onClose }: { batch: Batch; onClose: () => void }) {
  const tx = useStaffText(TEXT);
  const [amount, setAmount] = useState('');
  const [error, setError] = useState<string | null>(null);
  const adjust = useAdjustBatch({
    onSuccess: () => {
      notificationOccurred('success');
      onClose();
    },
    onError: (err) => {
      logApiError('Failed to adjust the batch:', err);
      notificationOccurred('error');
      setError(getApiFieldError(err, 'quantity_left') ?? getApiErrorMessage(err) ?? tx('failed'));
    },
  });
  const fieldId = useId();

  const submit = () => {
    const quantity = amount.trim() === '0' ? 0 : parseQuantity(amount);
    if (quantity === null) {
      setError(tx('invalidQuantity'));
      return;
    }
    setError(null);
    hapticFeedback('medium');
    adjust.mutate({ id: batch.id, adjustment: { quantity_left: quantity } });
  };

  return (
    <Dialog
      open
      hideClose
      busy={adjust.isPending}
      onClose={onClose}
      title={tx('adjustTitle', { name: batchName(batch) })}
      footer={
        <>
          <Button variant="secondary" onClick={onClose} disabled={adjust.isPending}>
            {tx('cancel')}
          </Button>
          <Button onClick={submit} loading={adjust.isPending}>
            {tx('save')}
          </Button>
        </>
      }
    >
      <div className="flex flex-col gap-1.5">
        <label htmlFor={fieldId} className="text-footnote font-bold text-fg-muted">
          {tx('setAmount')}
        </label>
        <input
          id={fieldId}
          type="text"
          inputMode="decimal"
          data-autofocus
          value={amount}
          onChange={(e) => setAmount(e.target.value)}
          className={fieldClass}
          placeholder={tx('quantityHint')}
        />
      </div>
      {error && (
        <p role="alert" className="text-footnote font-medium text-danger-soft-fg">
          {error}
        </p>
      )}
    </Dialog>
  );
}

// One dish: a single pot, or its open pots under their sum with each pot's own number and buttons below
function BatchCard({ group, finishing, onCount, onFinish }: { group: BatchGroup; finishing: number | null; onCount: (batch: Batch) => void; onFinish: (batch: Batch) => void }) {
  const language = useLanguageStore((state) => state.language);
  const tx = useStaffText(TEXT);
  const [batch] = group.pots;
  const several = group.pots.length > 1;
  const unit = unitLabel((batch.unit ?? 'piece') as MenuUnit, language);
  const { left, produced } = group;
  const percent = produced > 0 ? Math.max(0, Math.min(100, Math.round((left / produced) * 100))) : 0;
  const name = batchName(batch);
  const about = (pot: Batch) => `${pot.label ? `${pot.label} · ` : ''}${tx('startedAt', { time: formatTime(pot.started_at) })}`;
  const amount = (potLeft: number, total: number) => tx('of', { left: formatQuantityNumber(potLeft, language), total: formatQuantityNumber(total, language), unit });
  const buttons = (pot: Batch) => {
    const which = several ? `${name}, ${about(pot)}` : name;
    return (
      <div className="flex flex-wrap gap-2">
        {/* The guess is sold, the pot may still hold food: the staff go on selling until "Tugadi" */}
        {(pot.quantity_left ?? 0) <= 0 && <p className="basis-full text-footnote text-fg-muted">{tx('guessSold')}</p>}
        <Button variant="secondary" icon={Calculator} disabled={finishing === pot.id} onClick={() => onCount(pot)} className="grow basis-0" aria-label={`${tx('count')}: ${which}`}>
          {tx('count')}
        </Button>
        <Button variant="danger" icon={Lock} disabled={finishing === pot.id} onClick={() => onFinish(pot)} className="grow basis-0" aria-label={`${tx('finish')}: ${which}`}>
          {tx('finish')}
        </Button>
      </div>
    );
  };

  return (
    <article aria-label={name} className="flex flex-col gap-3 rounded-card border border-line bg-surface p-3">
      <div>
        <h3 className="truncate text-body font-bold text-fg">{name}</h3>
        {!several && <p className="truncate text-footnote text-fg-muted">{about(batch)}</p>}
      </div>

      <div className="flex flex-col gap-1.5">
        <div className="flex items-baseline justify-between gap-3">
          <span className="text-footnote text-fg-muted">{tx('left')}</span>
          <span className="text-headline font-bold text-fg">{amount(left, produced)}</span>
        </div>
        <div
          role="progressbar"
          aria-label={`${name}: ${tx('left')}`}
          aria-valuemin={0}
          aria-valuemax={100}
          aria-valuenow={percent}
          className="h-2 overflow-hidden rounded-full bg-surface-2"
        >
          <div className={cx('h-full rounded-full', percent <= 20 ? 'bg-warning' : 'bg-success')} style={{ width: `${percent}%` }} />
        </div>
      </div>

      {several ? (
        <ul className="flex flex-col gap-3">
          {group.pots.map((pot) => (
            <li key={pot.id} className="flex flex-col gap-2 border-t border-line pt-3">
              <div className="flex items-baseline justify-between gap-3">
                <span className="truncate text-footnote text-fg-muted">{about(pot)}</span>
                <span className="shrink-0 text-body font-medium text-fg">{amount(pot.quantity_left ?? 0, pot.quantity_produced ?? 0)}</span>
              </div>
              {buttons(pot)}
            </li>
          ))}
        </ul>
      ) : (
        buttons(batch)
      )}
    </article>
  );
}

function OpenBatchForm({ branchId, lastYields, products, onDone }: { branchId: number | undefined; lastYields: LastYield[]; products: ReturnType<typeof useBranchVariants>['data']; onDone: () => void }) {
  const tx = useStaffText(TEXT);
  const language = useLanguageStore((state) => state.language);
  const [productId, setProductId] = useState('');
  const [variantId, setVariantId] = useState('');
  // null: not touched, the field shows what the last pot of the dish gave
  const [typed, setTyped] = useState<string | null>(null);
  const [label, setLabel] = useState('');
  const [errors, setErrors] = useState<Record<string, string>>({});

  const product = (products ?? []).find((item) => String(item.product_id) === productId);
  const last = product ? lastYieldOf(lastYields, product.product_id, variantId === '' ? null : Number(variantId), product.variants.length === 1 ? product.variants[0]!.variant_id : null) : null;
  const quantity = typed ?? (last ? formatQuantityNumber(Number(last.actual), language) : '');
  const amount = parseQuantity(quantity);
  const measured = last?.unit === 'kg' || last?.unit === 'l';
  const lastPot = last && tx(measured ? 'lastPotMeasured' : 'lastPot', { n: formatQuantity(Number(last.actual), measured ? (last.unit as MenuUnit) : null, language) });
  // A number typed for one dish stays when the dish is corrected; an empty field takes the new dish's
  const forgetEmpty = () => setTyped((value) => (value === '' ? null : value));

  const open = useOpenBatch({
    onSuccess: () => {
      notificationOccurred('success');
      onDone();
    },
    onError: (err) => {
      logApiError('Failed to open the batch:', err);
      notificationOccurred('error');
      const found = getApiFieldErrors(err, ['product_id', 'quantity', 'label']);
      if (Object.keys(found).length > 0) setErrors(found);
      else void showAlert(getApiErrorMessage(err) || tx('failed'));
    },
  });

  const submit = () => {
    if (!product || amount === null) return;
    hapticFeedback('medium');
    setErrors({});
    open.mutate({
      ...(branchId === undefined ? {} : { branch_id: branchId }),
      product_id: product.product_id,
      ...(variantId ? { product_variant_id: Number(variantId) } : {}),
      quantity: amount,
      ...(label.trim() ? { label: label.trim() } : {}),
    });
  };

  // The one action of the open form, at the bottom
  useMainButton({ hostButton: true, text: tx('openAction'), onClick: submit, enabled: product !== undefined && amount !== null, progress: open.isPending });

  return (
    <Card className="flex flex-col gap-4">
      <h2 className="flex items-center gap-2 text-headline font-bold text-fg">
        <span className="flex size-8 items-center justify-center rounded-control bg-brand-soft text-brand-soft-fg">
          <CookingPot aria-hidden="true" className="size-5" />
        </span>
        {tx('openTitle')}
      </h2>
      <Field label={tx('product')} error={errors.product_id}>
        {(props) => (
          <select
            {...props}
            value={productId}
            onChange={(e) => {
              setProductId(e.target.value);
              setVariantId('');
              forgetEmpty();
            }}
            className={fieldClass}
          >
            <option value="">{tx('chooseProduct')}</option>
            {(products ?? []).map((item) => (
              <option key={item.product_id} value={item.product_id}>
                {item.name}
              </option>
            ))}
          </select>
        )}
      </Field>
      {product && product.variants.length > 1 && (
        <Field label={tx('variant')}>
          {(props) => (
            <select
              {...props}
              value={variantId}
              onChange={(e) => {
                setVariantId(e.target.value);
                forgetEmpty();
              }}
              className={fieldClass}
            >
              <option value="">{tx('allVariants')}</option>
              {product.variants.map((variant) => (
                <option key={variant.variant_id} value={variant.variant_id}>
                  {variant.name}
                </option>
              ))}
            </select>
          )}
        </Field>
      )}
      <Field label={tx('quantity')} hint={lastPot ?? tx('quantityHint')} error={errors.quantity}>
        {(props) => (
          // A tap on the ready number selects it, so that typing replaces it
          <input {...props} type="text" inputMode="decimal" value={quantity} onClick={(e) => typed === null && e.currentTarget.select()} onChange={(e) => setTyped(e.target.value)} className={fieldClass} />
        )}
      </Field>
      <Field label={tx('label')} error={errors.label}>
        {(props) => <input {...props} type="text" value={label} onChange={(e) => setLabel(e.target.value)} placeholder={tx('labelHint')} className={fieldClass} />}
      </Field>
    </Card>
  );
}

// The "qozon" of a branch: the open pots with what is left, a new count, "Tugadi" for an empty one, and opening a new one.
// The numbers are the backend's (it takes the portions off as orders come in).
export function BatchesPanel({ branchId, ready }: { branchId: number | undefined; ready: boolean }) {
  const tx = useStaffText(TEXT);
  const realtimeConnected = useRealtimeStore((state) => state.connected);
  const [adjusting, setAdjusting] = useState<Batch | null>(null);
  const [formOpen, setFormOpen] = useState(false);
  const [finishing, setFinishing] = useState<number | null>(null);

  const polling = { ...pollingQueryOptions(getPollInterval(POLL_INTERVAL_MS.stopList, realtimeConnected)), enabled: ready };
  const batches = useBatches({ branchId, ...polling });
  const products = useBranchVariants(branchId, { enabled: ready && formOpen });

  const finishBatch = useFinishBatch({
    onSuccess: () => notificationOccurred('success'),
    onError: (err) => {
      logApiError('Failed to finish the batch:', err);
      notificationOccurred('error');
      void showAlert(getApiErrorMessage(err) || tx('failed'));
    },
    onSettled: () => setFinishing(null),
  });

  const askFinish = async (batch: Batch) => {
    hapticFeedback('light');
    const ask = hasOtherPot(batches.data?.batches ?? [], batch) ? 'finishAskNext' : 'finishAsk';
    const confirmed = await showConfirm(tx(ask, { name: batchName(batch) }), { title: tx('finishTitle'), confirmText: tx('finish'), destructive: true });
    if (!confirmed) return;
    setFinishing(batch.id);
    finishBatch.mutate(batch.id);
  };

  if (!ready || (batches.isLoading && !batches.data)) return <CardSkeletons count={2} lines={3} label={tx('loading')} />;
  if (batches.error && !batches.data) return <InlineError onRetry={() => void batches.refetch()} retrying={batches.isRefetching} />;

  const list = groupBatches((batches.data?.batches ?? []).filter((batch) => batch.is_open));

  return (
    <div className="flex flex-col gap-4">
      {formOpen ? (
        <>
          <OpenBatchForm branchId={branchId} lastYields={batches.data?.lastYields ?? []} products={products.data} onDone={() => setFormOpen(false)} />
          <Button variant="secondary" onClick={() => setFormOpen(false)} fullWidth>
            {tx('cancel')}
          </Button>
        </>
      ) : (
        <Button icon={Plus} onClick={() => setFormOpen(true)} fullWidth>
          {tx('open')}
        </Button>
      )}

      {list.length === 0 ? (
        <EmptyState icon={CookingPot} title={tx('empty')} text={tx('emptyText')} />
      ) : (
        <ul className="flex flex-col gap-3">
          {list.map((group) => (
            <li key={group.key}>
              <BatchCard group={group} finishing={finishing} onCount={setAdjusting} onFinish={(batch) => void askFinish(batch)} />
            </li>
          ))}
        </ul>
      )}

      {adjusting && <AdjustDialog batch={adjusting} onClose={() => setAdjusting(null)} />}
    </div>
  );
}
