'use client';

import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import { SearchX, TriangleAlert } from 'lucide-react';
import { Button, ConfirmDialog, cx, EmptyState, formatMoney, InlineError } from '@rizqim/ui';
import { getApiErrorStatus, useMenuBranches, useStaffApi } from '@rizqim/staff';
import { useAccess } from '../AuthProvider';
import { useI18n } from '../I18nProvider';
import { describeError } from '../menu/serverError';
import { DEFAULT_TIMEZONE } from '../reports/period';
import { Frame } from '../photo/Frame';
import { usePhotoUrls, useWide } from '../photo/hooks';
import { photoKeys } from '../photo/kind';
import type { CheckProps } from '../photo/PhotoFlow';
import { PhotoViewer } from '../photo/PhotoViewer';
import { Problems } from '../photo/Problems';
import { SidePhoto } from '../photo/SidePhoto';
import { SkippedRow } from '../photo/SkippedRow';
import { LIST } from '../photo/styles';
import type { ApplyResult, StockImport, StockLine } from './api';
import { editOf, tally as tallyOf, withEdit, type Edits } from './check';
import { isMore } from './decimal';
import { stockDraft } from './draft';
import { LineRow, type LineActions } from './LineRow';
import { LineSheet } from './LineSheet';
import { useApply, type ByLine } from './useApply';
import { mainWords, paperLine, sameAsText, subtitle } from './words';

const calm = () => window.matchMedia?.('(prefers-reduced-motion: reduce)').matches ?? false;

function goTo(element: HTMLElement | null | undefined): void {
  element?.focus({ preventScroll: true });
  element?.scrollIntoView?.({ block: 'center', behavior: calm() ? 'auto' : 'smooth' });
}

// The one list: what was read, what is doubtful about it in yellow, and one button.
export function Checking({ kind, current, arrived, onSending, onDone, onDiscarded }: CheckProps<StockImport, ApplyResult>) {
  const { t, language } = useI18n();
  const words = { t, language };
  const api = useStaffApi();
  const queryClient = useQueryClient();
  const wide = useWide();
  const timezone = useAccess()?.timezone ?? DEFAULT_TIMEZONE;
  const branches = useMenuBranches().data ?? [];
  const { lines, photos } = current;
  const draft = useMemo(() => stockDraft(current.branch_id), [current.branch_id]);
  const [edits, setEdits] = useState<Edits>(() => draft.read(current.id));
  useEffect(() => draft.keep(current.id, edits), [draft, current.id, edits]);

  const [opened, setOpened] = useState<StockLine | null>(null);
  const [viewer, setViewer] = useState<{ line: StockLine | null; n: number } | null>(null);
  const [discarding, setDiscarding] = useState(false);
  const [looked, setLooked] = useState<StockLine | null>(null);
  // Beside the list stands the photo of the line the person is at, until another one is chosen
  const [tab, setTab] = useState<number | null>(null);
  // What the server refused, by line; one that is being corrected is no longer refused
  const [byLine, setByLine] = useState<ByLine>({});
  // Each refusal shows its first line once, however much is typed afterwards
  const [refusal, setRefusal] = useState<{ key: string } | null>(null);
  const list = useRef<HTMLDivElement>(null);
  const main = useRef<HTMLButtonElement>(null);

  const tally = useMemo(() => tallyOf(lines, edits), [lines, edits]);
  const { urls, failed: photosFailed, retry } = usePhotoUrls(kind, current.id, useMemo(() => photos.map((photo) => photo.n), [photos]));
  const { apply, sending, problems } = useApply({
    kind,
    current,
    tally,
    setEdits,
    onRefused: (refused, first) => {
      setByLine(refused);
      setRefusal(first === null ? null : { key: first });
    },
    onSending,
    onDone,
  });
  const discard = useMutation({
    mutationFn: () => kind.discard(api, current.id),
    // Somebody applied it meanwhile: the step says so
    onError: (error) => {
      if (getApiErrorStatus(error) === 409) void queryClient.refetchQueries({ queryKey: photoKeys.one(kind, current.id), exact: true });
    },
  });

  useEffect(() => {
    if (!refusal) return;
    const row = list.current?.querySelector(`[data-line="${CSS.escape(refusal.key)}"]`);
    goTo(row?.querySelector<HTMLElement>('input') ?? row?.querySelector<HTMLElement>('button'));
  }, [refusal]);

  const next = useCallback(() => {
    const fields = [...(list.current?.querySelectorAll<HTMLElement>('input[data-open]') ?? [])];
    const from = document.activeElement;
    const others = fields.filter((field) => field !== from);
    goTo(others.find((field) => from && from.compareDocumentPosition(field) & Node.DOCUMENT_POSITION_FOLLOWING) ?? others[0] ?? main.current);
  }, []);
  const edit = useCallback<LineActions['edit']>((line, change) => {
    setByLine((old) => (old[line.key] ? Object.fromEntries(Object.entries(old).filter(([key]) => key !== line.key)) : old));
    setEdits((old) => withEdit(old, line, change));
  }, []);
  const actions = useMemo<LineActions>(
    () => ({
      edit,
      look: (line) => {
        setLooked(line);
        setTab(null);
      },
      open: setOpened,
      next,
    }),
    [edit, next, setLooked, setTab, setOpened],
  );

  const nothing = tally.rows.length === 0;
  const press = () => {
    if (nothing) discard.mutate(undefined, { onSuccess: () => onDiscarded(false), onError: () => setDiscarding(true) });
    else if (tally.open > 0) goTo(list.current?.querySelector<HTMLElement>('input[data-open]'));
    else void apply();
  };

  const branch = branches.length > 1 ? branches.find((one) => one.id === current.branch_id) : undefined;
  const where = branch && t('rcpt_formBranch', { name: branch.name });

  if (lines.length === 0) {
    return (
      <Frame kind={kind} bar={t('ph_start')} title={t('ph_start')} arrived={arrived}>
        <EmptyState
          icon={SearchX}
          title={t('sph_none_title')}
          text={t('sph_none_text')}
          action={
            <Button loading={discard.isPending} onClick={() => discard.mutate(undefined, { onSuccess: () => onDiscarded(true) })}>
              {t('ph_other_photos')}
            </Button>
          }
        />
        <Problems list={discard.error ? [describeError(discard.error, t).message] : []} />
      </Frame>
    );
  }

  const found = t('sph_found', { n: lines.length });
  const doubt = subtitle(tally, t);
  const asked = tally.rows.find((row) => row.asksQuantity || row.asksEach !== null);
  const first = photos[0]?.n ?? 1;
  const marked = looked && photos.some((photo) => photo.n === looked.photo) ? looked : (tally.rows.find((row) => row.open.length > 0)?.line ?? null);
  const side = tab ?? marked?.photo ?? first;
  const reason = paperLine(tally, current.paper.total, words);

  const button = (
    <Button
      ref={main}
      size={wide ? 'md' : 'lg'}
      loading={sending || (nothing && discard.isPending)}
      onClick={press}
      className={cx(wide ? 'min-h-12 shrink-0' : 'min-h-13.5', tally.open > 0 && 'bg-warning-soft! text-warning-soft-fg!')}
    >
      {mainWords(tally, t)}
    </Button>
  );
  const total = isMore(tally.total) && (
    <div className={cx(!wide && 'px-1')}>
      <p className="flex flex-wrap items-baseline justify-between gap-x-2 text-headline font-bold text-fg">
        <span>{t('sph_total')}</span> <span className="tabular-nums">{formatMoney(tally.total, language)}</span>
      </p>
      {reason && <p className="mt-1 text-body text-fg-muted">{reason}</p>}
    </div>
  );
  const rows = (
    <ul className={cx(LIST, wide && 'rounded-b-none! border-b-0')}>
      {tally.rows.map((row) => (
        <LineRow key={row.line.key} row={row} wide={wide} errors={byLine[row.line.key]} actions={actions} />
      ))}
    </ul>
  );

  const content = (
    <div ref={list} inert={sending} className="flex min-w-0 flex-col gap-4">
      <Problems list={problems} />
      {photosFailed && <InlineError title={t('ph_photos_failed')} message={t('ph_photos_retry')} retryLabel={t('retry')} onRetry={retry} />}
      {current.same_as && (
        <p role="note" className="flex items-start gap-2.5 rounded-card bg-warning-soft px-4 py-3 text-body font-bold text-warning-soft-fg">
          <TriangleAlert aria-hidden="true" className="mt-0.5 size-5 shrink-0" />
          {sameAsText(current.same_as, timezone, words)}
        </p>
      )}
      {!wide && asked && (
        <button
          type="button"
          aria-label={`${t('sph_photo_alt', { n: asked.line.photo })}. ${t('ph_line_open')}`}
          onClick={() => setViewer({ line: asked.line, n: asked.line.photo })}
          className="h-37.5 w-full cursor-zoom-in overflow-hidden rounded-[20px] bg-surface-2 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
        >
          {urls[asked.line.photo] && (
            // eslint-disable-next-line @next/next/no-img-element -- an object URL of an authenticated picture
            <img src={urls[asked.line.photo]} alt="" className="size-full object-cover" style={{ objectPosition: `50% ${Math.round((asked.line.box ? asked.line.box.y + asked.line.box.h / 2 : 0.5) * 100)}%` }} />
          )}
        </button>
      )}
      <div className="@container">
        {tally.rows.length > 0 && rows}
        {wide && (
          <div className={cx('sticky bottom-0 z-10 flex flex-wrap items-center justify-between gap-4 border border-line bg-surface px-4 py-3.5', tally.rows.length > 0 ? 'rounded-b-card' : 'rounded-card')}>
            <div className="min-w-0 flex-1">{total}</div>
            {button}
          </div>
        )}
      </div>
      {!wide && total}
      {tally.skipped.length > 0 && (
        <section className="flex flex-col gap-2">
          <h2 className="px-1 text-body font-bold text-fg">{t('sph_skipped')}</h2>
          <ul className={LIST}>
            {tally.skipped.map(({ line, target }) => (
              <SkippedRow key={line.key} name={target.name} onBack={() => edit(line, { skip: false })} />
            ))}
          </ul>
        </section>
      )}
      <Button variant="ghost" className="self-center text-fg-muted!" onClick={() => setDiscarding(true)}>
        {t('ph_discard')}
      </Button>
    </div>
  );

  return (
    <Frame
      kind={kind}
      bar={t('ph_start')}
      title={wide ? t('sph_check_title') : found}
      text={[wide && `${found}.`, doubt, where && `${where}.`].filter(Boolean).join(' ')}
      arrived={arrived}
      beside={
        !asked && (
          <Button variant="secondary" className="bg-surface!" onClick={() => setViewer({ line: null, n: first })}>
            {t('sph_photo')}
          </Button>
        )
      }
      actions={!wide && button}
    >
      <p role="status" className="sr-only">
        {tally.open > 0 ? mainWords(tally, t) : ''}
      </p>
      {wide ? (
        <div className="grid grid-cols-[minmax(0,36fr)_minmax(0,64fr)] items-start gap-5">
          <SidePhoto kind={kind} photos={photos} urls={urls} n={side} marked={marked} onChoose={setTab} onOpen={() => setViewer({ line: marked, n: side })} />
          {content}
        </div>
      ) : (
        content
      )}
      {opened && (
        <LineSheet
          line={opened}
          edit={editOf(opened, edits)}
          branchId={current.branch_id}
          photo={photos.find((photo) => photo.n === opened.photo)}
          url={urls[opened.photo]}
          wide={wide}
          errors={byLine[opened.key]}
          actions={actions}
          onClose={() => setOpened(null)}
        />
      )}
      {viewer && <PhotoViewer kind={kind} photos={photos} urls={urls} line={viewer.line} start={viewer.n} onClose={() => setViewer(null)} />}
      {discarding && (
        <ConfirmDialog
          title={t('ph_discard_title')}
          text={t('sph_discard_text')}
          confirmLabel={t('ph_discard_yes')}
          cancelLabel={t('ph_cancel')}
          closeLabel={t('ph_close')}
          busy={discard.isPending}
          error={discard.error ? describeError(discard.error, t).message : null}
          onConfirm={() => discard.mutate(undefined, { onSuccess: () => onDiscarded(false) })}
          onClose={() => setDiscarding(false)}
        />
      )}
    </Frame>
  );
}
