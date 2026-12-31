'use client';

import { useEffect, useMemo, useRef, useState, type ReactNode } from 'react';
import { CheckCircle2, SearchX } from 'lucide-react';
import { Button, CardSkeletons, cx, EmptyState, fieldClass, formatNumber, InlineError } from '@rizqim/ui';
import { useOwnerCategories, useOwnerProducts, type Category } from '@rizqim/staff';
import { useI18n } from '../I18nProvider';
import { describeError } from '../menu/serverError';
import type { ApplyResult, ImportItem, MenuImport } from './api';
import { AskCard, openField } from './AskCard';
import { editOf, frameOf, isPrice, isRenamed, nameOf, openPricesOf, separateDishes, shownItems, sortOut, twoPrices, withTyped, type Existing, type HeadingGroup, type MenuDish } from './check';
import { DiscardDialog } from './DiscardDialog';
import { DishFields, DishRow, ExistingRow, LIST, SkippedRow } from './DishRows';
import { DishSheet } from './DishSheet';
import { Frame } from './Frame';
import { useDiscard, usePhotoUrls, useWide } from './hooks';
import { PhotoViewer } from './PhotoViewer';
import { Problems } from './Problems';
import { useApply, type ByDish, type OwnRequest } from './useApply';
import { useCheck } from './useCheck';
import { mainWords, separateWords } from './words';

interface CheckingProps {
  current: MenuImport;
  arrived: boolean;
  onRequest: (own: OwnRequest) => void;
  onDone: (result: ApplyResult) => void;
  // Thrown away: `again` starts with new photos, otherwise it is back to the menu
  onDiscarded: (again: boolean) => void;
}

export function Checking(props: CheckingProps) {
  const { t } = useI18n();
  const categories = useOwnerCategories();
  const products = useOwnerProducts();
  if (categories.data && products.data) return <CheckList {...props} categories={categories.data} menu={products.data} />;
  const failed = [categories, products].filter((query) => query.isError);
  return (
    <Frame bar={t('mph_check_bar')} title={t('mph_found', { n: props.current.items.length })} arrived={props.arrived}>
      {failed.length > 0 ? (
        <InlineError title={t('loadErrorTitle')} message={describeError(failed[0]?.error, t).message} retryLabel={t('retry')} retrying={failed.some((query) => query.isFetching)} onRetry={() => failed.forEach((query) => void query.refetch())} />
      ) : (
        <CardSkeletons count={3} lines={2} label={t('loading')} />
      )}
    </Frame>
  );
}

function CheckList({ current: read, arrived, onRequest, onDone, onDiscarded, categories, menu }: CheckingProps & { categories: Category[]; menu: readonly MenuDish[] }) {
  const { t, language } = useI18n();
  const wide = useWide();
  const [opened, setOpened] = useState<ImportItem | null>(null);
  const [viewer, setViewer] = useState<{ item: ImportItem | null; n: number } | null>(null);
  const [discarding, setDiscarding] = useState(false);
  // Beside the dishes stands the photo of the dish the person is at, until another one is chosen
  const [tab, setTab] = useState<number | null>(null);
  // What the server refused, by dish; one that is being corrected is no longer refused
  const [byDish, setByDish] = useState<ByDish>({});
  const [refusal, setRefusal] = useState<ByDish | null>(null);
  // The main button was pressed with something left: what is typed and not right says why, until it is typed on
  const [insist, setInsist] = useState(false);
  const { edits, setEdits, looked, actions, list, status, firstOpen } = useCheck(read.id, language, {
    see: (item) => (wide ? setTab(null) : setViewer({ item, n: item.photo })),
    open: setOpened,
    touched: ({ key }) => {
      setInsist(false);
      setByDish((old) => (old[key] ? Object.fromEntries(Object.entries(old).filter(([other]) => other !== key)) : old));
    },
  });
  const separate = useMemo(() => separateDishes(read.items, menu), [read.items, menu]);
  // Dishes that were found on the menu under the name they were given here
  const [found, setFound] = useState<ReadonlyMap<string, Existing>>(new Map());
  const renamed = read.items.flatMap((item) => (item.existing && isRenamed(item, editOf(item, edits)) ? [item.key] : [])).join();
  const current = useMemo(() => ({ ...read, items: shownItems(read.items, menu, new Set(renamed.split(',')), found) }), [read, menu, renamed, found]);
  const { items, photos } = current;
  // What was to be added and is on the menu by now left the list: it is said which, until the button is pressed again
  const [before, setBefore] = useState(items);
  const [taken, setTaken] = useState<string[]>([]);
  if (before !== items) {
    setBefore(items);
    const gone = items.filter((item) => item.existing && !editOf(item, edits)?.skip && before.some((old) => old.key === item.key && old.name === item.name && !old.existing));
    if (gone.length > 0) setTaken([...taken, ...gone.map((item) => t('mph_quoted', { name: nameOf(item, editOf(item, edits)) }))]);
  }
  function refused(dishes: ByDish) {
    setByDish(dishes);
    setRefusal(dishes);
  }
  const known = useMemo(() => new Set(categories.map((category) => category.id)), [categories]);
  const names = useMemo(() => new Map(categories.map((category) => [category.id, category.name])), [categories]);
  const sorted = useMemo(() => sortOut(items, edits, known), [items, edits, known]);
  const { urls, error: photosError, retry } = usePhotoUrls(current.id, useMemo(() => photos.map((photo) => photo.n), [photos]));
  const { apply, sending, problems } = useApply({ current, edits, setEdits, known, onFound: (more) => setFound((old) => new Map([...old, ...more])), onRefused: refused, onRequest, onDone });
  const trouble = taken.length === 0 ? problems : [...problems, t('mph_taken', { names: taken.slice(0, 3).join(', ') + (taken.length > 3 ? ` (+${taken.length - 3})` : '') })];
  const discard = useDiscard(current.id, onDiscarded);
  // A refusal is read at its dish: gone to once, when it arrives and the list may be used again
  const answered = useRef<ByDish | null>(null);
  useEffect(() => {
    if (sending || refusal === null || answered.current === refusal) return;
    answered.current = refusal;
    const key = Object.keys(refusal)[0];
    if (key === undefined) return;
    const row = list.current?.querySelector<HTMLElement>(`[data-dish="${key}"]`);
    row?.querySelector<HTMLElement>('input, button')?.focus({ preventScroll: true });
    row?.scrollIntoView?.({ block: 'center' });
  }, [refusal, sending, list]);

  const open = sorted.openPrices + sorted.openGroups > 0;
  const nothing = sorted.toAdd + sorted.toReprice === 0;
  const asked = items.some((item) => !item.existing && item.variants.some((variant) => !isPrice(variant.price)));

  const press = () => {
    if (nothing) return discard.mutate(false, { onError: () => setDiscarding(true) });
    setTaken([]);
    if (!open) return void apply();
    setInsist(true);
    const said = withTyped(edits, items);
    if (said !== edits) {
      setEdits(() => said);
      // The fields that are said now are gone from the page first
      requestAnimationFrame(() => firstOpen(false));
    } else firstOpen(true);
  };

  if (items.length === 0) {
    return (
      <Frame bar={t('mph_check_bar')} title={t('mph_start')} arrived={arrived}>
        <EmptyState
          icon={SearchX}
          title={t('mph_none_title')}
          text={t('mph_none_text')}
          action={
            <Button loading={discard.isPending} onClick={() => discard.mutate(true)}>
              {t('mph_other_photos')}
            </Button>
          }
        />
        <Problems list={discard.error ? [describeError(discard.error, t).message] : []} />
      </Frame>
    );
  }

  const photoOf = (item: ImportItem) => photos.find((photo) => photo.n === item.photo);
  const noteOf = (item: ImportItem) => (isRenamed(item, editOf(item, edits)) ? undefined : separateWords(separate.get(item.key), t));
  const Row = wide ? DishFields : DishRow;
  const rows = (own: readonly ImportItem[]) => (
    <ul className={LIST}>
      {own.map((item) => (
        <Row key={item.key} item={item} items={items} insist={insist} edit={editOf(item, edits)} note={noteOf(item)} errors={byDish[item.key]} actions={actions} />
      ))}
    </ul>
  );
  const heading = 'px-1 text-body font-bold text-fg';
  const marked = looked && photos.some((photo) => photo.n === looked.photo) ? looked : (sorted.asked[0] ?? null);
  const side = tab ?? marked?.photo ?? photos[0]?.n ?? 1;

  const main = (
    <Button
      size={wide ? 'md' : 'lg'}
      loading={sending || (nothing && discard.isPending)}
      onClick={press}
      className={cx(!wide && 'min-h-13.5', open && 'bg-warning-soft! text-warning-soft-fg!')}
    >
      {mainWords(sorted, t)}
    </Button>
  );

  const dishes = (
    // What was sent is what stands here: nothing in it is changed on the way
    <div ref={list} inert={sending} aria-busy={sending || undefined} className={cx('flex min-w-0 flex-col gap-5', sending && 'opacity-60')}>
      {photosError && <InlineError title={t('mph_photos_failed')} message={describeError(photosError, t).message} retryLabel={t('retry')} onRetry={retry} />}
      <p role="status" className="sr-only">
        {open ? mainWords(sorted, t) : asked ? t('mph_all_priced') : ''}
      </p>
      {asked && (
        <section className={cx('flex flex-col gap-3', wide && sorted.asked.length > 0 && 'gap-0! overflow-hidden rounded-card border border-line bg-surface pt-4')}>
          <h2
            ref={status}
            tabIndex={-1}
            className={cx('outline-none', sorted.asked.length > 0 ? 'px-1 text-body font-bold text-warning-soft-fg' : 'flex items-center gap-3 rounded-card bg-success-soft px-4 py-3.5 text-body font-bold text-success-soft-fg', wide && sorted.asked.length > 0 && 'px-4!')}
          >
            {sorted.asked.length > 0 ? (
              t('mph_ask_title', { n: sorted.asked.reduce((sum, item) => sum + openPricesOf(item, editOf(item, edits), items), 0) })
            ) : (
              <>
                <CheckCircle2 aria-hidden="true" className="size-5.5 shrink-0" />
                {t('mph_all_priced')}
              </>
            )}
          </h2>
          {sorted.asked.length > 0 && (
            <ul className={cx('flex flex-col', !wide && 'gap-3')}>
              {sorted.asked.map((item) => (
                <AskCard key={item.key} item={item} edit={editOf(item, edits)} items={items} photo={photoOf(item)} url={urls[item.photo]} wide={wide} insist={insist} note={noteOf(item)} error={byDish[item.key] && Object.values(byDish[item.key] ?? {}).join(' ')} actions={actions} />
              ))}
            </ul>
          )}
        </section>
      )}
      {sorted.groups.map((group) => (
        <GroupSection key={group.key} group={group} categories={categories} onChoose={(id) => setEdits((old) => ({ ...old, groups: { ...old.groups, [group.key]: id } }))}>
          {group.items.length > 0 && rows(group.items)}
        </GroupSection>
      ))}
      {sorted.sections.map((section) => (
        <section key={section.categoryId} className="flex flex-col gap-2">
          <h2 className={heading}>
            {names.get(section.categoryId)} · {section.items.length}
          </h2>
          {rows(section.items)}
        </section>
      ))}
      {sorted.existing.length > 0 && (
        <section className="flex flex-col gap-2">
          <h2 className={heading}>{t('mph_existing')}</h2>
          <ul className={LIST}>
            {sorted.existing.map((item) => {
              const changed = byDish[item.key]?.changed;
              const prices = twoPrices(item, edits);
              // Changed to what the paper says: nothing is left to choose
              const same = prices !== null && prices.menu === prices.paper;
              const error = changed ? t(same ? 'mph_price_same_now' : 'mph_price_changed', { price: formatNumber(Number(changed), language) }) : Object.values(byDish[item.key] ?? {}).join(' ');
              return <ExistingRow key={item.key} item={item} items={items} edits={edits} error={error || undefined} actions={actions} />;
            })}
          </ul>
        </section>
      )}
      {sorted.skipped.length > 0 && (
        <section className="flex flex-col gap-2">
          <h2 className={heading}>{t('mph_skipped')}</h2>
          <ul className={LIST}>
            {sorted.skipped.map((item) => (
              <SkippedRow key={item.key} item={item} edit={editOf(item, edits)} actions={actions} />
            ))}
          </ul>
        </section>
      )}
      <Button variant="ghost" className="self-center text-fg-muted!" onClick={() => setDiscarding(true)}>
        {t('mph_discard')}
      </Button>
    </div>
  );

  return (
    <Frame
      bar={t('mph_check_bar')}
      title={t('mph_found', { n: items.length })}
      arrived={arrived}
      beside={
        <Button variant="secondary" className="bg-surface!" onClick={() => setViewer({ item: null, n: photos[0]?.n ?? 1 })}>
          {t('mph_photos')}
        </Button>
      }
      actions={main}
      trouble={trouble}
    >
      {wide ? (
        <div className="grid grid-cols-[minmax(0,5fr)_minmax(0,7fr)] items-start gap-6">
          <aside className="sticky top-20 flex flex-col gap-3">
            <button
              type="button"
              onClick={() => setViewer({ item: marked, n: side })}
              aria-label={`${t('mph_photo_alt', { n: side })}. ${t('mph_line_open')}`}
              className="relative mx-auto block max-w-full cursor-zoom-in overflow-hidden rounded-card bg-surface-2 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
              style={sideSize(photos.find((photo) => photo.n === side))}
            >
              {/* eslint-disable-next-line @next/next/no-img-element -- an object URL of an authenticated picture */}
              {urls[side] && <img src={urls[side]} alt="" className="size-full" />}
              {marked?.box && marked.photo === side && <Mark item={marked} />}
            </button>
            {photos.length > 1 && (
              <div role="group" aria-label={t('mph_photos')} className="flex flex-wrap gap-2">
                {photos.map((photo) => (
                  <button
                    key={photo.n}
                    type="button"
                    aria-pressed={photo.n === side}
                    onClick={() => setTab(photo.n)}
                    className={cx(
                      'min-h-11 rounded-control border border-line px-4 text-body font-bold focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand',
                      photo.n === side ? 'bg-fg text-surface' : 'bg-surface text-fg',
                    )}
                  >
                    {t('mph_photo_n', { n: photo.n })}
                  </button>
                ))}
              </div>
            )}
          </aside>
          <div onFocusCapture={() => setTab(null)}>{dishes}</div>
        </div>
      ) : (
        dishes
      )}

      {opened && (
        <DishSheet
          item={opened}
          items={items}
          edits={edits}
          categories={categories}
          known={known}
          photo={photoOf(opened)}
          url={urls[opened.photo]}
          wide={wide}
          errors={byDish[opened.key]}
          actions={actions}
          onClose={() => setOpened(null)}
        />
      )}
      {viewer && <PhotoViewer photos={photos} urls={urls} item={viewer.item} start={viewer.n} onClose={() => setViewer(null)} />}
      {discarding && <DiscardDialog discard={discard} onClose={() => setDiscarding(false)} />}
    </Frame>
  );
}

// As large as the window lets it be, all of it in sight
const sideSize = (photo: { width: number; height: number } | undefined) => {
  const ratio = photo && photo.width && photo.height ? photo.width / photo.height : 3 / 4;
  return { aspectRatio: ratio, width: `min(100%, calc((100dvh - 172px) * ${ratio}))` };
};

function Mark({ item }: { item: ImportItem }) {
  if (!item.box) return null;
  const { x, y, w, h } = frameOf(item.box);
  return <span data-testid="line-mark" className="absolute rounded-control border-3 border-brand transition-[top,left] duration-150 motion-reduce:transition-none" style={{ left: `${x * 100}%`, top: `${y * 100}%`, width: `${w * 100}%`, height: `${h * 100}%` }} />;
}

// The dishes under one heading of the paper that is no category of the menu: one choice for all of them
function GroupSection({ group, categories, onChoose, children }: { group: HeadingGroup; categories: Category[]; onChoose: (id: number) => void; children: ReactNode }) {
  const { t } = useI18n();
  const open = group.categoryId === null;
  return (
    <section className="flex flex-col gap-2">
      <label className="flex flex-col gap-2">
        <span className={cx('px-1 text-body font-bold [overflow-wrap:anywhere]', open ? 'text-warning-soft-fg' : 'text-fg')}>{group.key ? t('mph_group_ask', { name: group.key }) : t('mph_group_rest')}</span>
        <select data-open={open ? '' : undefined} value={group.categoryId ?? ''} onChange={(event) => onChoose(Number(event.target.value))} className={cx(fieldClass, 'min-h-12 font-bold', open ? openField : 'bg-surface!')}>
          {open && <option value="">{t('mph_group_choose')}</option>}
          {categories.map((category) => (
            <option key={category.id} value={category.id}>
              {category.name}
            </option>
          ))}
        </select>
      </label>
      {children}
    </section>
  );
}
