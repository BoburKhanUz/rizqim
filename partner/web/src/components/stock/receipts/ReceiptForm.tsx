'use client';

import { useRef, useState } from 'react';
import Link from 'next/link';
import { Camera, Plus, Trash2 } from 'lucide-react';
import { Button, buttonClasses, Card, ConfirmDialog, Field, fieldClass, formatMoney, InlineError } from '@rizqim/ui';
import {
  getPriceJumpLines,
  isStaffApiError,
  isUnknownOutcome,
  UNITS_OF_BASE,
  useCreateStockReceipt,
  useStockIngredients,
  type StockPriceJumpLine,
  type StockPurchase,
  type StockReceiptInput,
  type StockUnitKey,
} from '@rizqim/staff';
import { useI18n } from '../../I18nProvider';
import { decimalInput, ErrorText } from '../../costing/ingredients/shared';
import { IngredientDialog } from '../../costing/ingredients/IngredientDialog';
import { describeError, unplacedMessages } from '../../menu/serverError';
import { photoHref } from '../../stockphoto/kind';
import { fromTiyin, newReceiptKey, remainingTiyin } from './amounts';

const MAX_LINES = 50;

interface Line {
  id: number;
  ingredientId: number | null;
  quantity: string;
  unit: StockUnitKey | null;
  amount: string;
}

const emptyLine = (id: number, ingredientId: number | null = null): Line => ({ id, ingredientId, quantity: '', unit: null, amount: '' });

interface Props {
  branchId: number;
  branchName: string;
  // The bozorlik expense the stock-in is for; null: a plain one
  expense: StockPurchase | null;
  // Preselected on the first line (from the ingredients screen)
  ingredientId: number | null;
  // May add a new ingredient here
  canAddIngredient: boolean;
  // Entering from photos is switched on: offered for an expense, whose link leads straight to this form
  photo?: boolean;
  onClose: () => void;
  // replayed: the server already had this stock-in under the key and wrote nothing
  onSaved: (replayed: boolean) => void;
}

// One stock-in under one idempotency key. A definite refusal (4xx) wrote nothing: the next save takes a new key. After an
// unknown outcome the key stays, edited lines or not, so the receipt cannot be written twice: if the first save did get
// through, the server answers with it (`replayed`) and the person is told it had been saved before.
export function ReceiptForm({ branchId, branchName, expense, ingredientId, canAddIngredient, photo = false, onClose, onSaved }: Props) {
  const { t, language } = useI18n();
  const key = useRef<string | null>(null);
  // A save of this form got no answer: its key is kept until the server answers with a receipt
  const [unknown, setUnknown] = useState(false);
  const unanswered = useRef(false);
  const nextId = useRef(1);
  const [lines, setLines] = useState<Line[]>(() => [emptyLine(0, ingredientId ?? expense?.suggested_ingredient_id ?? null)]);
  const [note, setNote] = useState('');
  const [adding, setAdding] = useState<number | null>(null);
  // lines: the server's, each with the number of the form line it speaks of
  const [jump, setJump] = useState<{ message: string; input: StockReceiptInput; lines: Array<StockPriceJumpLine & { n: number }> } | null>(null);
  const ingredients = useStockIngredients(branchId);
  const save = useCreateStockReceipt((saved) => onSaved(saved.replayed === true));

  const list = ingredients.data ?? [];
  const change = (id: number, patch: Partial<Line>) => setLines((current) => current.map((line) => (line.id === id ? { ...line, ...patch } : line)));

  const rows = lines.map((line) => {
    const item = list.find((candidate) => candidate.id === line.ingredientId) ?? null;
    const units = item ? UNITS_OF_BASE[item.base_unit] : [];
    const unit = line.unit && units.includes(line.unit) ? line.unit : (item?.base_unit ?? null);
    const quantity = decimalInput(line.quantity);
    const amount = line.amount.trim() === '' ? null : decimalInput(line.amount, { decimals: 2 });
    const badQuantity = line.quantity.trim() !== '' && (quantity === null || /^0*(\.0*)?$/.test(quantity));
    const badAmount = line.amount.trim() !== '' && amount === null;
    const ready = item !== null && unit !== null && quantity !== null && !badQuantity && !badAmount;
    return { line, item, units, unit, quantity, amount, badQuantity, badAmount, ready };
  });
  // An untouched extra line is left out
  const filled = rows.filter((row) => row.line.ingredientId !== null || row.line.quantity !== '' || row.line.amount !== '');
  const ready = filled.length > 0 && filled.every((row) => row.ready);

  // The server sends the expense's money only to someone who may see it
  const left = expense?.remaining_amount != null ? remainingTiyin(expense.remaining_amount, rows.map((row) => row.amount)) : null;

  const send = (input: StockReceiptInput) =>
    save.mutate(input, {
      onError: (error) => {
        if (isUnknownOutcome(error)) {
          // Also the key of a confirmed price jump, which the refusal before it had already replaced
          key.current = input.idempotency_key;
          unanswered.current = true;
          setUnknown(true);
        } else if (!unanswered.current || (isStaffApiError(error) && error.reason === 'idempotency_key_reused')) {
          key.current = null;
        }
        const named = getPriceJumpLines(error);
        if (named === null) return;
        // `index` counts the lines that were sent; untouched ones were left out
        const numbered = named.map((line) => ({ ...line, n: rows.findIndex((row) => row.line.id === filled[line.index]?.line.id) + 1 }));
        setJump({ message: describeError(error, t).message, input, lines: numbered });
      },
    });

  const submit = () => {
    key.current ??= newReceiptKey();
    send({
      branch_id: branchId,
      idempotency_key: key.current,
      note: note.trim() || null,
      ...(expense ? { cash_movement_uuid: expense.uuid } : {}),
      lines: filled.map((row) => ({
        ingredient_id: row.item!.id,
        quantity: row.quantity!,
        unit: row.unit!,
        ...(row.amount === null ? {} : { amount: row.amount }),
      })),
    });
  };

  const priceJump = getPriceJumpLines(save.error) !== null;
  const error = save.error && !priceJump ? describeError(save.error, t) : null;
  const general = error ? (Object.keys(error.fields).length === 0 ? error.message : unplacedMessages(error.fields, /^lines\.\d+\.|^note$/).join(' ') || null) : null;
  // The server names a line by its place in what was sent
  const fieldOf = (id: number, field: string) => {
    const index = filled.findIndex((row) => row.line.id === id);
    return index < 0 ? undefined : error?.fields[`lines.${index}.${field}`];
  };

  return (
    <Card className="flex flex-col gap-4 border-brand" aria-label={t('rcpt_formTitle')}>
      <div>
        <h2 className="text-headline font-bold text-fg">{t('rcpt_formTitle')}</h2>
        <p className="text-footnote text-fg-muted">{t('rcpt_formBranch', { name: branchName })}</p>
        {expense && (
          <p className="text-footnote font-bold text-fg">
            {t(`rcpt_cat_${expense.category}`)}
            {expense.note ? ` · ${expense.note}` : ''}
          </p>
        )}
        {left !== null && (
          <p data-testid="remaining" aria-live="polite" className={left < 0 ? 'text-body font-bold text-warning-soft-fg' : 'text-body font-bold text-fg'}>
            {t(left < 0 ? 'rcpt_over' : 'rcpt_remaining', { amount: formatMoney(fromTiyin(Math.abs(left)), language) })}
          </p>
        )}
        {photo && expense && (
          <Link href={photoHref(branchId, expense.uuid)} className={buttonClasses({ variant: 'secondary', className: 'mt-2' })}>
            <Camera aria-hidden="true" className="size-4.5 shrink-0" />
            {t('ph_start')}
          </Link>
        )}
      </div>

      {ingredients.isError && (
        <InlineError title={t('loadErrorTitle')} message={describeError(ingredients.error, t).message} retryLabel={t('retry')} retrying={ingredients.isFetching} onRetry={() => void ingredients.refetch()} />
      )}

      <ul className="flex flex-col gap-3">
        {rows.map((row, index) => {
          const n = index + 1;
          const id = row.line.id;
          return (
            <li key={id} className="flex flex-wrap items-start gap-2 border-b border-line pb-3">
              <Field label={t('rcpt_ingredient', { n })} error={fieldOf(id, 'ingredient_id')} className="min-w-[min(100%,13rem)] flex-1">
                {(control) => (
                  <select {...control} className={fieldClass} value={row.line.ingredientId ?? ''} onChange={(event) => change(id, { ingredientId: event.target.value ? Number(event.target.value) : null, unit: null })}>
                    <option value="">{ingredients.isPending ? t('loading') : t('rcpt_choose')}</option>
                    {list.map((item) => (
                      <option key={item.id} value={item.id}>
                        {item.name}
                      </option>
                    ))}
                  </select>
                )}
              </Field>
              <Field label={t('rcpt_quantity', { n })} error={fieldOf(id, 'quantity') ?? (row.badQuantity ? t('rcpt_badNumber') : undefined)} className="w-32">
                {(control) => <input {...control} inputMode="decimal" className={fieldClass} value={row.line.quantity} onChange={(event) => change(id, { quantity: event.target.value })} />}
              </Field>
              <Field label={t('rcpt_unit', { n })} error={fieldOf(id, 'unit')} className="w-28">
                {(control) => (
                  <select {...control} className={fieldClass} value={row.unit ?? ''} disabled={row.item === null} onChange={(event) => change(id, { unit: event.target.value as StockUnitKey })}>
                    {row.units.map((unit) => (
                      <option key={unit} value={unit}>
                        {t(`rcpt_u_${unit}`)}
                      </option>
                    ))}
                  </select>
                )}
              </Field>
              <Field label={t('rcpt_amount', { n })} error={fieldOf(id, 'amount') ?? (row.badAmount ? t('rcpt_badNumber') : undefined)} className="w-40">
                {(control) => <input {...control} inputMode="decimal" className={fieldClass} value={row.line.amount} onChange={(event) => change(id, { amount: event.target.value })} />}
              </Field>
              <div className="flex gap-1 pt-6">
                {canAddIngredient && (
                  <Button variant="ghost" icon={Plus} aria-label={t('rcpt_newIngredient', { n })} onClick={() => setAdding(id)}>
                    {t('rcpt_new')}
                  </Button>
                )}
                {lines.length > 1 && <Button variant="ghost" icon={Trash2} aria-label={t('rcpt_removeLine', { n })} onClick={() => setLines((current) => current.filter((line) => line.id !== id))} />}
              </div>
            </li>
          );
        })}
      </ul>
      <p className="text-footnote text-fg-muted">{t('rcpt_amountHint')}</p>
      {lines.length < MAX_LINES && (
        <div>
          <Button variant="secondary" icon={Plus} onClick={() => setLines((current) => [...current, emptyLine(nextId.current++)])}>
            {t('rcpt_addLine')}
          </Button>
        </div>
      )}
      <Field label={t('rcpt_note')} error={error?.fields.note}>
        {(control) => <input {...control} className={fieldClass} value={note} maxLength={255} onChange={(event) => setNote(event.target.value)} />}
      </Field>
      <ErrorText message={general} />
      {unknown && (
        <p role="alert" className="text-footnote font-bold text-warning-soft-fg">
          {t('rcpt_unknown')}
        </p>
      )}
      <div className="flex flex-wrap gap-2">
        <Button loading={save.isPending} disabled={!ready} onClick={submit}>
          {t('rcpt_save')}
        </Button>
        <Button variant="secondary" onClick={onClose} disabled={save.isPending}>
          {t('rcpt_cancel')}
        </Button>
      </div>

      {adding !== null && (
        <IngredientDialog
          ingredient={null}
          rawOnly
          onClose={() => setAdding(null)}
          onSaved={(saved) => {
            void ingredients.refetch();
            change(adding, { ingredientId: saved.id, unit: null });
            setAdding(null);
          }}
        />
      )}
      {jump && (
        <ConfirmDialog
          title={t('rcpt_jumpTitle')}
          text={jump.message}
          extra={
            jump.lines.length > 0 && (
              <ul className="flex flex-col gap-2 text-body text-fg">
                {jump.lines.map((line) => (
                  <li key={line.index}>
                    <span className="font-bold">{t('rcpt_jumpLine', { n: line.n, name: line.name })}</span>
                    {line.current_price != null && <span className="block text-footnote">{t('rcpt_jumpCurrent', { amount: formatMoney(line.current_price, language) })}</span>}
                    {line.new_price != null && <span className="block text-footnote">{t('rcpt_jumpNew', { amount: formatMoney(line.new_price, language) })}</span>}
                  </li>
                ))}
              </ul>
            )
          }
          confirmLabel={t('rcpt_jumpConfirm')}
          cancelLabel={t('rcpt_jumpBack')}
          closeLabel={t('rcpt_close')}
          tone="primary"
          busy={save.isPending}
          onConfirm={() => {
            const input = { ...jump.input, confirm: true };
            setJump(null);
            send(input);
          }}
          onClose={() => setJump(null)}
        />
      )}
    </Card>
  );
}
