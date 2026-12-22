'use client';

import Link from 'next/link';
import { useState } from 'react';
import { Card, CardSkeletons, Field, fieldClass, InlineError, PageHeader, Section } from '@rizqim/ui';
import { useI18n } from '../../I18nProvider';
import { describeError } from '../../menu/serverError';
import { CostingGate } from '../ingredients/shared';
import { useRecipeChoices, type RecipeChoice } from './choices';

// /costing/recipes: what a recipe can be written for
export function RecipePickerView() {
  const { t } = useI18n();
  return (
    <>
      <PageHeader title={t('cost_recipesTitle')} subtitle={t('cost_recipesSubtitle')} />
      <CostingGate>{() => <Picker />}</CostingGate>
    </>
  );
}

function Picker() {
  const { t } = useI18n();
  const [search, setSearch] = useState('');
  const choices = useRecipeChoices();
  const q = search.trim().toLowerCase();
  const match = (list: RecipeChoice[]) => list.filter((item) => item.label.toLowerCase().includes(q));
  const groups = [
    { title: t('cost_recipesDishes'), list: match(choices.dishes) },
    { title: t('cost_recipesModifiers'), list: match(choices.modifiers) },
    { title: t('cost_recipesPrepared'), list: match(choices.prepared) },
  ].filter((group) => group.list.length > 0);

  if (choices.isPending) return <CardSkeletons count={2} lines={3} label={t('loading')} />;

  return (
    <div className="flex flex-col gap-4">
      {choices.error ? <InlineError title={t('loadErrorTitle')} message={describeError(choices.error, t).message} retryLabel={t('retry')} onRetry={choices.refetch} /> : null}
      <Field label={t('cost_search')} className="max-w-sm">
        {(control) => <input {...control} className={fieldClass} value={search} onChange={(event) => setSearch(event.target.value)} />}
      </Field>
      {groups.length === 0 && <p className="text-fg-muted">{t('cost_recipesEmpty')}</p>}
      {groups.map((group) => (
        <Section key={group.title} title={group.title}>
          <Card>
            <ul className="flex flex-col">
              {group.list.map((item) => (
                <li key={`${item.target}:${item.id}`}>
                  <Link href={`/costing/recipes/${item.target}/${item.id}`} className="flex min-h-11 items-center px-3 hover:bg-surface-2">
                    {item.label}
                  </Link>
                </li>
              ))}
            </ul>
          </Card>
        </Section>
      ))}
    </div>
  );
}
