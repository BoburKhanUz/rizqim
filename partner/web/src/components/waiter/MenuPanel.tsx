'use client';

import { useState, type Dispatch, type SetStateAction } from 'react';
import { ArrowLeft, Search } from 'lucide-react';
import {
  canAddPosLine,
  checkPosModifierGroup,
  checkPosQuantity,
  posModifierBounds,
  posProblemOf,
  posQuantityRule,
  useAddPosRound,
  usePosCatalog,
  type PosCatalog,
  type PosLineInput,
  type PosModifier,
  type PosModifierGroup,
  type PosModifierPick,
  type PosOrder,
  type PosProduct,
  type PosVariant,
} from '@rizqim/staff';
import { Button, cx, Dialog, Field, fieldClass, formatMoney, IconButton, InlineError, Spinner } from '@rizqim/ui';
import { useI18n, useT } from '../I18nProvider';
import { ActionNotice, Stepper } from './parts';
import type { WaiterAction } from './useWaiterAction';
import { useWaiter } from './WaiterShell';

// The generated type intersects the arrays of a product, which loses the POS fields in callbacks: one view of them
type Group = Omit<PosModifierGroup, 'modifiers'> & { modifiers: Array<PosModifier & { is_available: boolean }> };
type Dish = Omit<PosProduct, 'variants' | 'modifier_groups'> & { variants: PosVariant[]; modifier_groups: Group[] };
const dishesOf = (catalog: PosCatalog) => catalog.products as unknown as Dish[];

export interface CartLine {
  key: number;
  product: Dish;
  variant: PosVariant;
  quantity: number;
  picks: PosModifierPick[];
  note: string;
}

// Quantities are sent with at most three decimals
const round3 = (value: number) => Math.round(value * 1000) / 1000;
const unitLabel = (variant: PosVariant) => (variant.unit === 'piece' ? '' : variant.unit);

// The browser has no screen for a combo's slots or for weighing later; those dishes go in at the till or in the app
const unsupported = (product: Dish): 'waiter_combo' | 'waiter_weightLater' | null => {
  if ((product as { combo?: unknown }).combo) return 'waiter_combo';
  return product.weight_mode ? 'waiter_weightLater' : null;
};

const nextKey = (cart: CartLine[]) => cart.reduce((max, line) => Math.max(max, line.key), 0) + 1;

export function MenuPanel({
  order,
  cart,
  setCart,
  action,
  offline,
  onDone,
}: {
  order: PosOrder;
  cart: CartLine[];
  setCart: Dispatch<SetStateAction<CartLine[]>>;
  action: WaiterAction;
  offline: boolean;
  onDone: () => void;
}) {
  const t = useT();
  const { bootstrap, pollMs } = useWaiter();
  const catalog = usePosCatalog({}, { refetchInterval: pollMs, refetchOnMount: 'always' });
  const [search, setSearch] = useState('');
  const [category, setCategory] = useState<number | null>(null);
  const [picking, setPicking] = useState<{ product: Dish; variant?: PosVariant } | null>(null);
  const [cartOpen, setCartOpen] = useState(false);
  const locked = action.locked;

  // A plain dish goes into the cart at one tap; anything with a choice opens its dialog
  const tap = (product: Dish, variant?: PosVariant) => {
    const variants = variant ? [variant] : product.variants;
    const only = variants.length === 1 ? variants[0] : undefined;
    if (only && only.unit === 'piece' && product.modifier_groups.length === 0) {
      setCart((lines) => {
        const same = lines.find((line) => line.variant.uuid === only.uuid && line.picks.length === 0 && line.note === '');
        if (same) return lines.map((line) => (line === same ? { ...line, quantity: line.quantity + 1 } : line));
        return [...lines, { key: nextKey(lines), product, variant: only, quantity: 1, picks: [], note: '' }];
      });
      return;
    }
    setPicking({ product, variant });
  };

  return (
    <>
      <div className="flex items-center gap-2">
        <IconButton icon={ArrowLeft} label={t('waiter_back')} onClick={onDone} />
        <h1 className="text-title font-bold text-fg">{t('waiter_addItems')}</h1>
      </div>
      <ActionNotice failure={action.failure} busy={action.busy} />
      {!catalog.data && catalog.isError && (
        <InlineError title={t('loadErrorTitle')} message={posProblemOf(catalog.error).message} retryLabel={t('waiter_retry')} onRetry={() => void catalog.refetch()} />
      )}
      {!catalog.data && !catalog.isError && <Spinner />}
      {catalog.data && (
        <Menu
          catalog={catalog.data}
          quickItems={bootstrap.quick_items.filter((item) => item.hall_id === null || item.hall_id === order.hall?.id)}
          search={search}
          setSearch={setSearch}
          category={category}
          setCategory={setCategory}
          disabled={locked}
          onTap={tap}
        />
      )}
      {cart.length > 0 && (
        <div className="sticky bottom-0 z-10 -mx-3 mt-auto border-t border-line bg-surface p-3">
          <Button size="lg" fullWidth onClick={() => setCartOpen(true)}>
            {t('waiter_cart', { n: cart.length })}
          </Button>
        </div>
      )}
      {picking && (
        <ProductDialog
          product={picking.product}
          initialVariant={picking.variant}
          onClose={() => setPicking(null)}
          onAdd={(line) => {
            setCart((lines) => [...lines, { ...line, key: nextKey(lines) }]);
            setPicking(null);
          }}
        />
      )}
      {cartOpen && <CartSheet order={order} cart={cart} setCart={setCart} action={action} offline={offline} onClose={() => setCartOpen(false)} onSent={onDone} />}
    </>
  );
}

function Menu({
  catalog,
  quickItems,
  search,
  setSearch,
  category,
  setCategory,
  disabled,
  onTap,
}: {
  catalog: PosCatalog;
  quickItems: Array<{ product_id: number; variant_uuid: string; name: string; variant_name: string | null }>;
  search: string;
  setSearch: (value: string) => void;
  category: number | null;
  setCategory: (id: number | null) => void;
  disabled: boolean;
  onTap: (product: Dish, variant?: PosVariant) => void;
}) {
  const t = useT();
  const { language } = useI18n();
  const needle = search.trim().toLocaleLowerCase();
  const inCategory = (product: Dish) =>
    category === null || product.category_id === category || catalog.categories.find((c) => c.id === product.category_id)?.parent_id === category;
  const dishes = dishesOf(catalog);
  const products = dishes.filter((product) => (needle ? product.name.toLocaleLowerCase().includes(needle) : inCategory(product)));
  const top = catalog.categories.filter((c) => c.parent_id === null || !catalog.categories.some((p) => p.id === c.parent_id));
  const quick = quickItems.flatMap((item) => {
    const product = dishes.find((p) => p.id === item.product_id);
    const variant = product?.variants.find((v) => v.uuid === item.variant_uuid);
    return product && variant && unsupported(product) === null ? [{ item, product, variant }] : [];
  });
  return (
    <>
      {quick.length > 0 && (
        <div role="group" aria-label={t('waiter_quick')} className="flex flex-wrap gap-2">
          {quick.map(({ item, product, variant }) => (
            <Button
              key={item.variant_uuid}
              variant="secondary"
              disabled={disabled || !product.is_available || !variant.is_available}
              onClick={() => onTap(product, variant)}
            >
              + {item.name}
              {item.variant_name ? ` (${item.variant_name})` : ''}
            </Button>
          ))}
        </div>
      )}
      <div className="relative">
        <Search aria-hidden="true" className="absolute left-3 top-1/2 size-4 -translate-y-1/2 text-fg-subtle" />
        <input type="search" aria-label={t('waiter_search')} placeholder={t('waiter_search')} value={search} onChange={(e) => setSearch(e.target.value)} className={cx(fieldClass, 'pl-9')} />
      </div>
      <div role="group" aria-label={t('waiter_categories')} className="-mx-3 flex gap-2 overflow-x-auto px-3">
        {[{ id: null as number | null, name: t('waiter_allCategories') }, ...top].map((c) => (
          <Button key={c.id ?? 'all'} variant={category === c.id ? 'primary' : 'secondary'} aria-pressed={category === c.id} onClick={() => setCategory(c.id)} className="shrink-0">
            {c.name}
          </Button>
        ))}
      </div>
      {products.length === 0 && <p className="text-footnote text-fg-muted">{t('waiter_emptyMenu')}</p>}
      <ul className="flex flex-col gap-2">
        {products.map((product) => {
          const blocked = unsupported(product);
          const off = !product.is_available || !product.variants.some((v) => v.is_available);
          const reason = product.unavailable_reason ?? product.variants.find((v) => !v.is_available)?.unavailable_reason;
          const remainders = catalog.availability.batches.filter((batch) => batch.product_id === product.id && batch.quantity_left !== null);
          const left = remainders.reduce((sum, batch) => sum + Number(batch.quantity_left), 0);
          const first = product.variants[0];
          return (
            <li key={product.id}>
              <button
                type="button"
                disabled={disabled || off || blocked !== null}
                onClick={() => onTap(product)}
                className="flex min-h-14 w-full items-center justify-between gap-3 rounded-card border border-line bg-surface p-3 text-left focus-visible:outline-2 focus-visible:outline-brand disabled:opacity-60"
              >
                <span className="min-w-0">
                  <span className="block text-body font-bold text-fg">{product.name}</span>
                  {off && <span className="block text-footnote font-bold text-danger-soft-fg">{reason === 'sold_out' ? t('waiter_soldOut') : t('waiter_stopped')}</span>}
                  {!off && remainders.length > 0 && <span className="block text-footnote text-fg-muted">{t('waiter_left', { n: round3(left) })}</span>}
                  {blocked && <span className="block text-footnote text-fg-muted">{t(blocked)}</span>}
                </span>
                {first && (
                  <span className="shrink-0 text-footnote text-fg-muted">
                    {formatMoney(first.price, language)}
                    {product.variants.length > 1 ? ` ${t('waiter_from')}` : ''}
                  </span>
                )}
              </button>
            </li>
          );
        })}
      </ul>
    </>
  );
}

function ProductDialog({
  product,
  initialVariant,
  onClose,
  onAdd,
}: {
  product: Dish;
  initialVariant?: PosVariant;
  onClose: () => void;
  onAdd: (line: Omit<CartLine, 'key'>) => void;
}) {
  const t = useT();
  const { language } = useI18n();
  const [variant, setVariant] = useState<PosVariant | undefined>(initialVariant ?? product.variants.find((v) => v.is_available) ?? product.variants[0]);
  const [quantity, setQuantity] = useState(() => (variant ? String(posQuantityRule(variant).minimum) : '1'));
  const [picks, setPicks] = useState<PosModifierPick[]>(() =>
    product.modifier_groups.flatMap((group) => group.modifiers.filter((m) => m.is_default && m.is_available).map((m) => ({ id: m.uuid, quantity: 1 }))),
  );
  const [note, setNote] = useState('');
  if (!variant) return null;

  const rule = posQuantityRule(variant);
  const amount = Number(quantity.replace(',', '.'));
  const problem = checkPosQuantity(variant, amount);
  const countOf = (id: string) => picks.find((pick) => pick.id === id)?.quantity ?? 0;
  const setCount = (groupId: number, id: string, count: number) => {
    const group = product.modifier_groups.find((g) => g.id === groupId);
    // A group of one choice behaves as radio buttons
    const single = group?.max_select === 1;
    setPicks((current) => [
      ...current.filter((pick) => pick.id !== id && !(single && count > 0 && group.modifiers.some((m) => m.uuid === pick.id))),
      ...(count > 0 ? [{ id, quantity: count }] : []),
    ]);
  };
  const choose = (next: PosVariant) => {
    setVariant(next);
    setQuantity(String(posQuantityRule(next).minimum));
  };

  return (
    <Dialog
      open
      title={product.name}
      closeLabel={t('waiter_close')}
      onClose={onClose}
      footer={
        <Button disabled={!canAddPosLine(product, variant, amount, picks)} onClick={() => onAdd({ product, variant, quantity: round3(amount), picks, note: note.trim() })}>
          {t('waiter_add')}
        </Button>
      }
    >
      {product.variants.length > 1 && (
        <fieldset className="flex flex-col gap-1">
          <legend className="text-footnote font-bold text-fg-muted">{t('waiter_variant')}</legend>
          {product.variants.map((v) => (
            <label key={v.uuid} className="flex min-h-11 items-center gap-3 text-body text-fg">
              <input type="radio" name="variant" checked={v.uuid === variant.uuid} disabled={!v.is_available} onChange={() => choose(v)} className="size-5" />
              <span className="flex-1">{v.name ?? product.name}</span>
              <span className="text-footnote text-fg-muted">{v.is_available ? formatMoney(v.price, language) : t('waiter_soldOut')}</span>
            </label>
          ))}
        </fieldset>
      )}
      {rule.measured ? (
        <Field
          label={`${t('waiter_quantity')} (${unitLabel(variant)})`}
          hint={t('waiter_quantityHint', { min: rule.minimum, unit: unitLabel(variant), step: rule.step })}
          error={problem ? t(`waiter_qty_${problem}`) : undefined}
        >
          {(props) => <input {...props} inputMode="decimal" value={quantity} onChange={(e) => setQuantity(e.target.value)} className={fieldClass} />}
        </Field>
      ) : (
        <div className="flex items-center justify-between gap-2">
          <span className="text-body font-bold text-fg">{t('waiter_quantity')}</span>
          <Stepper label={t('waiter_quantity')} value={quantity} onDown={() => setQuantity(String(amount - 1))} onUp={() => setQuantity(String(amount + 1))} downDisabled={amount <= 1} />
        </div>
      )}
      {product.modifier_groups.map((group) => {
        const { min, max } = posModifierBounds(group);
        const wrong = checkPosModifierGroup(group, picks);
        const hint = [min === 1 ? t('waiter_group_required') : min > 1 ? t('waiter_group_min', { n: min }) : '', max !== null && max > 1 ? t('waiter_group_max', { n: max }) : ''].filter(Boolean).join(' · ');
        return (
          <fieldset key={group.id} className="flex flex-col gap-1">
            <legend className="text-footnote font-bold text-fg-muted">{group.name}</legend>
            {hint && <p className={cx('text-footnote', wrong ? 'font-bold text-danger-soft-fg' : 'text-fg-muted')}>{hint}</p>}
            {group.modifiers.map((m) => (
              <div key={m.uuid} className="flex min-h-11 items-center gap-3 text-body text-fg">
                <label className="flex min-h-11 flex-1 items-center gap-3">
                  <input type="checkbox" checked={countOf(m.uuid) > 0} disabled={!m.is_available} onChange={(e) => setCount(group.id, m.uuid, e.target.checked ? 1 : 0)} className="size-5" />
                  <span className="flex-1">{m.name}</span>
                </label>
                {Number(m.price_delta) !== 0 && <span className="text-footnote text-fg-muted">+{formatMoney(m.price_delta, language)}</span>}
                {m.max_quantity > 1 && countOf(m.uuid) > 0 && (
                  <Stepper
                    label={m.name}
                    value={String(countOf(m.uuid))}
                    onDown={() => setCount(group.id, m.uuid, countOf(m.uuid) - 1)}
                    onUp={() => setCount(group.id, m.uuid, countOf(m.uuid) + 1)}
                    upDisabled={countOf(m.uuid) >= m.max_quantity}
                  />
                )}
              </div>
            ))}
          </fieldset>
        );
      })}
      <Field label={t('waiter_note')}>{(props) => <input {...props} value={note} maxLength={200} onChange={(e) => setNote(e.target.value)} className={fieldClass} />}</Field>
    </Dialog>
  );
}

function CartSheet({
  order,
  cart,
  setCart,
  action,
  offline,
  onClose,
  onSent,
}: {
  order: PosOrder;
  cart: CartLine[];
  setCart: Dispatch<SetStateAction<CartLine[]>>;
  action: WaiterAction;
  offline: boolean;
  onClose: () => void;
  onSent: () => void;
}) {
  const t = useT();
  const add = useAddPosRound();
  const [hold, setHold] = useState(false);
  const locked = action.locked;
  const change = (key: number, patch: Partial<CartLine>) => setCart((lines) => lines.map((line) => (line.key === key ? { ...line, ...patch } : line)));

  const submit = () => {
    const lines: PosLineInput[] = cart.map((line) => ({ variantId: line.variant.uuid, quantity: line.quantity, modifiers: line.picks, note: line.note }));
    const round = { uuid: order.uuid, version: order.version, lines, hold };
    // The cart is emptied only by an answer: until then it is what "Qayta urinish" sends
    void action.run(async () => {
      await add.mutateAsync(round);
      setCart([]);
      onSent();
    });
  };

  return (
    <Dialog
      open
      title={t('waiter_cartTitle')}
      closeLabel={t('waiter_close')}
      busy={action.busy}
      onClose={onClose}
      footer={
        cart.length > 0 && (
          <Button size="lg" loading={action.busy} disabled={offline || locked} onClick={submit}>
            {hold ? t('waiter_save') : t('waiter_send')}
          </Button>
        )
      }
    >
      <ActionNotice failure={action.failure} busy={action.busy} />
      {offline && <p className="text-footnote font-bold text-danger-soft-fg">{t('waiter_offline')}</p>}
      {cart.length === 0 && <p className="text-footnote text-fg-muted">{t('waiter_cartEmpty')}</p>}
      <ul className="flex flex-col gap-3">
        {cart.map((line) => {
          const rule = posQuantityRule(line.variant);
          const names = line.picks.flatMap((pick) => {
            const name = line.product.modifier_groups.flatMap((g) => g.modifiers).find((m) => m.uuid === pick.id)?.name;
            return name ? [(pick.quantity ?? 1) > 1 ? `${name} ×${pick.quantity}` : name] : [];
          });
          return (
            <li key={line.key} className="flex flex-col gap-2 rounded-card border border-line p-3">
              <p className="text-body font-bold text-fg">
                {line.product.name}
                {line.variant.name ? ` (${line.variant.name})` : ''}
              </p>
              {names.length > 0 && <p className="text-footnote text-fg-muted">{names.join(', ')}</p>}
              <div className="flex items-center justify-between gap-2">
                <Stepper
                  label={line.product.name}
                  value={`${line.quantity}${rule.measured ? ` ${unitLabel(line.variant)}` : ''}`}
                  onDown={() => change(line.key, { quantity: round3(line.quantity - rule.step) })}
                  onUp={() => change(line.key, { quantity: round3(line.quantity + rule.step) })}
                  downDisabled={locked || checkPosQuantity(line.variant, round3(line.quantity - rule.step)) !== null}
                  upDisabled={locked}
                />
                <Button variant="ghost" disabled={locked} onClick={() => setCart((lines) => lines.filter((l) => l.key !== line.key))} aria-label={`${t('waiter_remove')}: ${line.product.name}`}>
                  {t('waiter_remove')}
                </Button>
              </div>
              <input
                aria-label={`${t('waiter_note')}: ${line.product.name}`}
                placeholder={t('waiter_note')}
                value={line.note}
                maxLength={200}
                disabled={locked}
                onChange={(e) => change(line.key, { note: e.target.value })}
                className={fieldClass}
              />
            </li>
          );
        })}
      </ul>
      <fieldset className="flex gap-2">
        {[false, true].map((value) => (
          <label key={String(value)} className="flex min-h-11 flex-1 items-center gap-2 rounded-control border border-line px-3 text-body font-bold text-fg">
            <input type="radio" name="fire" checked={hold === value} disabled={locked} onChange={() => setHold(value)} className="size-5" />
            {value ? t('waiter_hold') : t('waiter_sendNow')}
          </label>
        ))}
      </fieldset>
    </Dialog>
  );
}
