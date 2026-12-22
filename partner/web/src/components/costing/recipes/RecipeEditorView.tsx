'use client';

import Link from 'next/link';
import { useState } from 'react';
import { Copy, Plus, Soup, Trash2 } from 'lucide-react';
import { Button, Card, CardSkeletons, ConfirmDialog, Field, fieldClass, formatDate, formatMoney, InlineError, Notice, PageHeader, Pill, Section } from '@rizqim/ui';
import {
  getApiErrorStatus,
  RECIPE_TARGETS,
  UNITS_OF_BASE,
  useCostingIngredients,
  useRecipe,
  useRemoveRecipe,
  useSaveRecipe,
  type CostingIngredient,
  type RecipeLineView,
  type RecipeRef,
  type RecipeShow,
  type RecipeTargetKey,
  type RecipeUnitKey,
} from '@rizqim/staff';
import { useI18n } from '../../I18nProvider';
import { describeError, unplacedMessages } from '../../menu/serverError';
import { DataTable, Td, Th } from '../../reports/ui';
import { IngredientDialog } from '../ingredients/IngredientDialog';
import { CostingGate, decimalInput, ErrorText, trimDecimal } from '../ingredients/shared';
import { CopyDialog, OshDialog } from './RecipeDialogs';
import { useRecipeChoices } from './choices';

// /costing/recipes/[target]/[id]: one recipe. Every cost on the page is the server's: a line that was changed shows
// its figures again after saving.
export function RecipeEditorView({ target, id }: { target: string; id: string }) {
  const { t } = useI18n();
  const valid = (RECIPE_TARGETS as readonly string[]).includes(target) && /^\d+$/.test(id);
  return (
    <CostingGate>
      {(canManage) =>
        valid ? <Recipe key={`${target}:${id}`} target={{ target: target as RecipeTargetKey, id: Number(id) }} canManage={canManage} /> : <p>{t('cost_recipeBadTarget')}</p>
      }
    </CostingGate>
  );
}

function Recipe({ target, canManage }: { target: RecipeRef; canManage: boolean }) {
  const { t } = useI18n();
  const query = useRecipe(target);
  const ingredients = useCostingIngredients();
  // The form is filled once and filled again only on purpose (after a save, a copy, or "Yangilash")
  const [generation, setGeneration] = useState(0);
  const [notice, setNotice] = useState<string | null>(null);

  const reload = async (message: string | null) => {
    await query.refetch();
    setNotice(message);
    setGeneration((n) => n + 1);
  };

  const back = (
    <Link href="/costing/recipes" className="text-footnote font-bold underline">
      {t('cost_recipeBack')}
    </Link>
  );

  if (query.isPending || ingredients.isPending) return <CardSkeletons count={2} lines={3} label={t('loading')} />;
  const failed = query.error ?? ingredients.error;
  if (failed || !query.data || !ingredients.data) {
    return (
      <div className="flex flex-col gap-3">
        {back}
        <InlineError title={t('loadErrorTitle')} message={describeError(failed, t).message} retryLabel={t('retry')} retrying={query.isFetching} onRetry={() => void reload(null)} />
      </div>
    );
  }

  return (
    <div className="flex flex-col gap-4">
      {back}
      <PageHeader title={t('cost_recipeTitle', { name: query.data.name })} />
      <Notice message={notice} />
      <Summary data={query.data} target={target} />
      <RecipeForm
        key={generation}
        target={target}
        data={query.data}
        ingredients={ingredients.data}
        canManage={canManage}
        onDone={(message) => {
          setNotice(message);
          setGeneration((n) => n + 1);
        }}
        onReload={() => reload(null)}
      />
      <Versions data={query.data} />
    </div>
  );
}

// A dish sold by the batch (a qozon, or a variant that takes a part of a batch unit): the server says the recipe's
// yield is counted in batch units, not in what the till sells (TODO(A1): in the generated schema after regeneration)
const inBatchUnits = (data: RecipeShow) => (data as RecipeShow & { yield_in_batch_units?: boolean }).yield_in_batch_units === true;

function Summary({ data, target }: { data: RecipeShow; target: RecipeRef }) {
  const { t, language } = useI18n();
  const choices = useRecipeChoices();
  const product = target.target === 'product' ? choices.products.find((item) => item.id === target.id) : undefined;
  // One recipe for variants priced differently is usually a mistake (the costs would be the same)
  const shared = data.recipe !== null && new Set((product?.variants ?? []).map((variant) => String(variant.price))).size > 1;
  const batch = inBatchUnits(data);
  const unit = batch ? t('cost_unit_batch') : t(`cost_unit_${data.yield_unit}`);

  return (
    <div className="flex flex-col gap-2">
      {data.recipe ? (
        <p className="flex flex-wrap items-center gap-2">
          <span className="text-fg-muted">{t('cost_recipeUnitCost', { unit })}:</span>
          <span className="text-headline font-bold">{data.recipe.unit_cost !== null && data.recipe.status === 'ok' ? formatMoney(data.recipe.unit_cost, language) : '—'}</span>
          <Pill tone={data.recipe.status === 'ok' ? 'success' : 'warning'}>{t(`cost_status_${data.recipe.status}`)}</Pill>
        </p>
      ) : (
        <p className="text-fg-muted">{t('cost_recipeNone')}</p>
      )}
      {data.inherited && (
        <p className="text-footnote text-fg">
          {t('cost_recipeInherited', {
            k: trimDecimal(data.inherited.batch_consumption),
            cost: data.inherited.unit_cost !== null && data.inherited.status === 'ok' ? formatMoney(data.inherited.unit_cost, language) : t(`cost_status_${data.inherited.status}`),
          })}
        </p>
      )}
      {shared && <p className="text-footnote font-bold text-warning-soft-fg">{t('cost_recipeShared')}</p>}
      {batch && <p className="text-footnote font-bold text-warning-soft-fg">{t('cost_recipeBatchWarning')}</p>}
    </div>
  );
}

interface Row {
  key: number;
  ingredientId: number | null;
  quantity: string;
  unit: RecipeUnitKey;
  loss: string;
}

const rowOf = (line: RecipeLineView, key: number): Row => ({
  key,
  ingredientId: line.ingredient_id,
  quantity: trimDecimal(line.quantity),
  unit: line.unit,
  loss: trimDecimal(line.loss_percent) === '0' ? '' : trimDecimal(line.loss_percent),
});

// The saved line this row still is (then the server's figures apply to it)
const savedLine = (row: Row, data: RecipeShow) =>
  data.recipe?.lines.find((line) => {
    const saved = rowOf(line, row.key);
    return saved.ingredientId === row.ingredientId && saved.quantity === row.quantity && saved.unit === row.unit && saved.loss === row.loss;
  });

function RecipeForm({
  target,
  data,
  ingredients,
  canManage,
  onDone,
  onReload,
}: {
  target: RecipeRef;
  data: RecipeShow;
  ingredients: CostingIngredient[];
  canManage: boolean;
  onDone: (message: string) => void;
  onReload: () => Promise<void>;
}) {
  const { t, language } = useI18n();
  const [version] = useState(data.recipe?.version_no ?? 0);
  const [yieldQuantity, setYield] = useState(data.recipe ? trimDecimal(data.recipe.yield_quantity) : '1');
  const [note, setNote] = useState(data.recipe?.note ?? '');
  const [rows, setRows] = useState<Row[]>(() => (data.recipe?.lines ?? []).map(rowOf));
  const [nextKey, setNextKey] = useState(() => data.recipe?.lines.length ?? 0);
  const [dialog, setDialog] = useState<'copy' | 'osh' | 'ingredient' | 'remove' | null>(null);
  const save = useSaveRecipe(target, () => onDone(t('cost_recipeSaved')));
  const remove = useRemoveRecipe(target, () => onDone(t('cost_recipeRemoved')));

  // Figures of the saved version apply only while it is the one this form was filled from
  const current = (data.recipe?.version_no ?? 0) === version;
  const conflict = getApiErrorStatus(save.error) === 409 || getApiErrorStatus(remove.error) === 409;
  const error = save.error && !conflict ? describeError(save.error, t) : null;
  const negative = target.target === 'modifier';
  // A prepared ingredient takes raw ones only; an archived one stays only where it already is
  const pickable = ingredients.filter((item) => item.base_unit !== null && (target.target !== 'ingredient' || (item.kind === 'raw' && item.id !== target.id)));
  const known = (id: number | null) => {
    const item = ingredients.find((entry) => entry.id === id);
    if (item) return item;
    const line = data.recipe?.lines.find((entry) => entry.ingredient_id === id);
    return line ? { id: line.ingredient_id, name: line.name, base_unit: line.base_unit } : undefined;
  };

  const change = (key: number, patch: Partial<Row>) => setRows((list) => list.map((row) => (row.key === key ? { ...row, ...patch } : row)));
  const addRow = (item?: CostingIngredient) => {
    const unit = item?.base_unit ? (UNITS_OF_BASE[item.base_unit][0] as RecipeUnitKey) : 'g';
    setRows((list) => [...list, { key: nextKey, ingredientId: item?.id ?? null, quantity: '', unit, loss: '' }]);
    setNextKey((n) => n + 1);
  };

  const complete = rows.length > 0 && rows.every((row) => row.ingredientId !== null && row.quantity.trim() !== '') && yieldQuantity.trim() !== '';
  // What the person typed, tidied; a value that is no number goes as typed so that the server names the problem
  const clean = (value: string, options?: { decimals?: number; negative?: boolean }) => decimalInput(value, options) ?? value.trim();

  const submit = () =>
    save.mutate({
      expected_version: version,
      yield_quantity: clean(yieldQuantity),
      note: note.trim() || null,
      lines: rows.map((row) => ({
        ingredient_id: row.ingredientId as number,
        quantity: clean(row.quantity, { negative }),
        unit: row.unit,
        loss_percent: row.loss.trim() === '' ? '0' : clean(row.loss, { decimals: 2 }),
      })),
    });

  const unplaced = error ? unplacedMessages(error.fields, /^(yield_quantity|note|lines\.\d+\.(ingredient_id|quantity|unit|loss_percent))$/) : [];

  return (
    <Card>
      <div className="flex flex-col gap-3 p-3">
        {canManage && (
          <div className="flex flex-wrap gap-2">
            <Button variant="secondary" icon={Copy} onClick={() => setDialog('copy')}>
              {t('cost_copy')}
            </Button>
            {target.target === 'product' && (
              <Button variant="secondary" icon={Soup} onClick={() => setDialog('osh')}>
                {t('cost_osh')}
              </Button>
            )}
          </div>
        )}
        <Field label={t('cost_recipeYield', { unit: inBatchUnits(data) ? t('cost_unit_batch') : t(`cost_unit_${data.yield_unit}`) })} hint={t(inBatchUnits(data) ? 'cost_recipeYieldBatchHint' : 'cost_recipeYieldHint')} error={error?.fields.yield_quantity} className="max-w-sm">
          {(control) => <input {...control} inputMode="decimal" className={fieldClass} value={yieldQuantity} disabled={!canManage} onChange={(event) => setYield(event.target.value)} />}
        </Field>
        {negative && <p className="text-footnote text-fg-muted">{t('cost_recipeNegativeHint')}</p>}
        <DataTable caption={t('cost_recipeLines')}>
          <thead>
            <tr>
              <Th>{t('cost_recipeIngredient')}</Th>
              <Th>{t('cost_recipeQuantity')}</Th>
              <Th>{t('cost_recipeUnit')}</Th>
              <Th>{t('cost_recipeLoss')}</Th>
              <Th numeric>{t('cost_recipeGross')}</Th>
              <Th numeric>{t('cost_recipeCost')}</Th>
              <Th />
            </tr>
          </thead>
          <tbody>
            {rows.map((row, index) => {
              const n = index + 1;
              const chosen = known(row.ingredientId);
              const units: readonly RecipeUnitKey[] = chosen?.base_unit ? UNITS_OF_BASE[chosen.base_unit] : [row.unit];
              const saved = current ? savedLine(row, data) : undefined;
              const fieldError = (field: string) => error?.fields[`lines.${index}.${field}`];
              const label = (field: string) => t('cost_recipeLineN', { n, field });
              const options = pickable.filter((item) => item.id === row.ingredientId || !rows.some((other) => other.ingredientId === item.id));
              return (
                <tr key={row.key}>
                  <Td>
                    <select
                      className={`${fieldClass} min-w-40`}
                      aria-label={label(t('cost_recipeIngredient'))}
                      value={row.ingredientId ?? ''}
                      disabled={!canManage}
                      onChange={(event) => {
                        const item = ingredients.find((entry) => entry.id === Number(event.target.value));
                        const family = item?.base_unit ? UNITS_OF_BASE[item.base_unit] : null;
                        change(row.key, { ingredientId: item?.id ?? null, unit: family && !family.includes(row.unit) ? (family[0] as RecipeUnitKey) : row.unit });
                      }}
                    >
                      <option value="">{t('cost_recipeChoose')}</option>
                      {chosen && !options.some((item) => item.id === chosen.id) && <option value={chosen.id}>{chosen.name}</option>}
                      {options.map((item) => (
                        <option key={item.id} value={item.id}>
                          {item.name}
                        </option>
                      ))}
                    </select>
                    <ErrorText message={fieldError('ingredient_id')} />
                  </Td>
                  <Td>
                    <input inputMode="decimal" className={`${fieldClass} w-24`} aria-label={label(t('cost_recipeQuantity'))} value={row.quantity} disabled={!canManage} onChange={(event) => change(row.key, { quantity: event.target.value })} />
                    <ErrorText message={fieldError('quantity')} />
                  </Td>
                  <Td>
                    <select className={fieldClass} aria-label={label(t('cost_recipeUnit'))} value={row.unit} disabled={!canManage} onChange={(event) => change(row.key, { unit: event.target.value as RecipeUnitKey })}>
                      {units.map((unit) => (
                        <option key={unit} value={unit}>
                          {t(`cost_unit_${unit}`)}
                        </option>
                      ))}
                    </select>
                    <ErrorText message={fieldError('unit')} />
                  </Td>
                  <Td>
                    <input inputMode="decimal" className={`${fieldClass} w-20`} aria-label={label(t('cost_recipeLoss'))} value={row.loss} disabled={!canManage} onChange={(event) => change(row.key, { loss: event.target.value })} />
                    <ErrorText message={fieldError('loss_percent')} />
                  </Td>
                  <Td numeric muted>
                    {saved ? `${trimDecimal(saved.gross_quantity)} ${t(`cost_unit_${saved.unit}`)}` : '—'}
                  </Td>
                  <Td numeric>
                    {!saved ? <span className="text-footnote text-fg-muted">{t('cost_recipePending')}</span> : saved.price_missing || saved.cost === null ? <Pill tone="warning">{t('cost_status_price_missing')}</Pill> : formatMoney(saved.cost, language)}
                  </Td>
                  <Td>
                    {canManage && <Button variant="ghost" icon={Trash2} aria-label={t('cost_recipeRemoveLine', { n })} onClick={() => setRows((list) => list.filter((item) => item.key !== row.key))} />}
                  </Td>
                </tr>
              );
            })}
          </tbody>
        </DataTable>
        {canManage && (
          <>
            <div className="flex flex-wrap gap-2">
              <Button variant="secondary" icon={Plus} onClick={() => addRow()}>
                {t('cost_recipeAddLine')}
              </Button>
              <Button variant="ghost" icon={Plus} onClick={() => setDialog('ingredient')}>
                {t('cost_recipeNewIngredient')}
              </Button>
            </div>
            <Field label={t('cost_recipeNote')} error={error?.fields.note}>
              {(control) => <input {...control} className={fieldClass} value={note} maxLength={255} onChange={(event) => setNote(event.target.value)} />}
            </Field>
            {conflict ? (
              <div className="flex flex-wrap items-center gap-2">
                <ErrorText message={t('cost_recipeConflict')} />
                <Button variant="secondary" onClick={() => void onReload()}>
                  {t('cost_recipeReload')}
                </Button>
              </div>
            ) : (
              <ErrorText message={error ? (Object.keys(error.fields).length === 0 ? error.message : unplaced.join(' ') || null) : null} />
            )}
            <div className="flex flex-wrap gap-2">
              <Button loading={save.isPending} disabled={!complete || conflict} onClick={submit}>
                {t('cost_save')}
              </Button>
              {version > 0 && (
                <Button variant="danger" icon={Trash2} disabled={conflict} onClick={() => setDialog('remove')}>
                  {t('cost_recipeRemove')}
                </Button>
              )}
            </div>
          </>
        )}
      </div>
      {dialog === 'copy' && <CopyDialog target={target} hasRecipe={data.recipe !== null} onClose={() => setDialog(null)} onDone={() => onDone(t('cost_copyDone'))} />}
      {dialog === 'osh' && <OshDialog productId={target.id} onClose={() => setDialog(null)} onDone={() => onDone(t('cost_oshDone'))} />}
      {dialog === 'ingredient' && (
        <IngredientDialog
          ingredient={null}
          rawOnly={target.target === 'ingredient'}
          onClose={() => setDialog(null)}
          onSaved={(saved) => {
            setDialog(null);
            addRow(saved);
          }}
        />
      )}
      {dialog === 'remove' && (
        <ConfirmDialog
          title={t('cost_recipeRemoveTitle')}
          text={t('cost_recipeRemoveText')}
          confirmLabel={t('cost_recipeRemove')}
          cancelLabel={t('cost_cancel')}
          closeLabel={t('cost_close')}
          busy={remove.isPending}
          error={remove.error ? (conflict ? t('cost_recipeConflict') : describeError(remove.error, t).message) : null}
          onConfirm={() => remove.mutate(version)}
          onClose={() => setDialog(null)}
        />
      )}
    </Card>
  );
}

function Versions({ data }: { data: RecipeShow }) {
  const { t, language } = useI18n();
  return (
    <Section title={t('cost_versions')}>
      {data.versions.length === 0 ? (
        <p className="text-footnote text-fg-muted">{t('cost_versionsEmpty')}</p>
      ) : (
        <Card>
          <DataTable caption={t('cost_versions')}>
            <thead>
              <tr>
                <Th>{t('cost_version')}</Th>
                <Th>{t('cost_versionPeriod')}</Th>
                <Th>{t('cost_priceWho')}</Th>
                <Th numeric>{t('cost_versionThen')}</Th>
              </tr>
            </thead>
            <tbody>
              {data.versions.map((row) => (
                <tr key={row.version_no}>
                  <Td>{row.version_no}</Td>
                  <Td>
                    {formatDate(row.valid_from, language)} – {row.valid_to ? formatDate(row.valid_to, language) : t('cost_versionNow')}
                  </Td>
                  <Td muted>{row.author ?? '—'}</Td>
                  <Td numeric>{row.unit_cost_then !== null && row.status_then === 'ok' ? formatMoney(row.unit_cost_then, language) : t(`cost_status_${row.status_then}`)}</Td>
                </tr>
              ))}
            </tbody>
          </DataTable>
        </Card>
      )}
    </Section>
  );
}
