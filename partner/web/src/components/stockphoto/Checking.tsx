'use client';

import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { SearchX, TriangleAlert } from 'lucide-react';
import { Button, cx, EmptyState, formatMoney, InlineError } from '@rizqim/ui';
import { useMenuBranches } from '@rizqim/staff';
import { useAccess } from '../AuthProvider';
import { useI18n } from '../I18nProvider';
import { describeError } from '../menu/serverError';
import { DEFAULT_TIMEZONE } from '../reports/period';
import { DiscardDialog } from '../photo/DiscardDialog';
import { Frame } from '../photo/Frame';
import { useDiscard, useKeepFocus, usePhotoUrls, useWide } from '../photo/hooks';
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
import { mainWords, outText, paperLine, sameAsText, subtitle } from './words';

const calm = () => window.matchMedia?.('(prefers-reduced-motion: reduce)').matches ?? false;

function goTo(element: HTMLElement | null | undefined): void {
  element?.focus({ preventScroll: true });
  element?.scrollIntoView?.({ block: 'center', behavior: calm() ? 'auto' : 'smooth' });
}

// The one list: what was read, what is doubtful about it in yellow, and one button.
export function Checking({ kind, current, arrived, onRequest, onDone, onDiscarded }: CheckProps<StockImport, ApplyResult>) {
  const { t, language } = useI18n();
  const words = { t, language };
  const wide = useWide();
  const access = useAccess();
  const timezone = access?.timezone ?? DEFAULT_TIMEZONE;
  const userId = access?.userId ?? null;
  const branches = useMenuBranches().data ?? [];
  const { lines, photos } = current;
  const draft = useMemo(() => stockDraft(userId, current.branch_id), [userId, current.branch_id]);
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
  const { urls, error: photosError, retry } = usePhotoUrls(kind, current.id, useMemo(() => photos.map((photo) => photo.n), [photos]));
  const { apply, sending, problems } = useApply({
    kind,
    current,
    tally,
    timezone,
    setEdits,
    onRefused: (refused, first) => {
      setByLine(refused);
      setRefusal(first === null ? null : { key: first });
    },
    onRequest,
    onDone,
  });
  const discard = useDiscard(kind, current.id, onDiscarded);

  useKeepFocus(main, sending || discard.isPending);

  // Gone to once, when it arrives and the list may be used again
  const read = useRef<typeof refusal>(null);
  useEffect(() => {
    if (sending || !refusal || read.current === refusal) return;
    read.current = refusal;
    const row = list.current?.querySelector(`[data-line="${CSS.escape(refusal.key)}"]`);
    goTo(row?.querySelector<HTMLElement>('input') ?? row?.querySelector<HTMLElement>('button'));
  }, [refusal, sending]);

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
    if (nothing) discard.mutate(false, { onError: () => setDiscarding(true) });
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
            <Button loading={discard.isPending} onClick={() => discard.mutate(true)}>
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

  const notes = [
    current.same_as && `${sameAsText(current.same_as, timezone, words)} ${t('sph_same_twice')}`,
    current.lines_cut > 0 && t('sph_lines_cut', { n: current.lines_cut }),
    tally.rows.length > current.lines_max && t('sph_too_many_lines', { n: current.lines_max }),
  ].filter((note) => typeof note === 'string');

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
      <p className={cx('flex flex-wrap items-baseline gap-x-2 text-headline font-bold text-fg', !wide && 'justify-between')}>
        <span>{t('sph_total')}</span> <span className="min-w-0 tabular-nums [overflow-wrap:anywhere]">{formatMoney(tally.total, language)}</span>
      </p>
      {reason && <p className={cx('text-fg-muted', wide ? 'text-footnote' : 'mt-1 text-body')}>{reason}</p>}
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
    // What was sent is what stands here: nothing in it is changed on the way
    <div ref={list} inert={sending} aria-busy={sending || undefined} className="flex min-w-0 flex-col gap-4">
      {photosError && <InlineError title={t('ph_photos_failed')} message={`${describeError(photosError, t).message} ${t('ph_photos_retry')}`} retryLabel={t('retry')} onRetry={retry} />}
      {notes.map((note) => (
        <p key={note} role="note" className="flex items-start gap-2.5 rounded-card bg-warning-soft px-4 py-3 text-body font-bold text-warning-soft-fg">
          <TriangleAlert aria-hidden="true" className="mt-0.5 size-5 shrink-0" />
          {note}
        </p>
      ))}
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
            {problems.length > 0 && (
              <div className="basis-full">
                <Problems list={problems} />
              </div>
            )}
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
              <SkippedRow key={line.key} name={target.name} note={line.leave_out && outText(line.leave_out, t)} back={line.leave_out ? t('sph_take_in') : undefined} onBack={() => edit(line, { skip: false })} />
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
      trouble={wide ? [] : problems}
    >
      <p role="status" className="sr-only">
        {tally.open > 0 ? mainWords(tally, t) : ''}
      </p>
      {wide ? (
        <div className="grid grid-cols-[minmax(0,34fr)_minmax(0,66fr)] items-start gap-5">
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
      {discarding && <DiscardDialog words="sph" discard={discard} onClose={() => setDiscarding(false)} />}
    </Frame>
  );
}
