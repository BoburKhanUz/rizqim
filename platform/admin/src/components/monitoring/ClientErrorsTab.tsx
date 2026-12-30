'use client';

import { useState, type FormEvent } from 'react';
import { Bug, CheckCircle2, ChevronDown, ChevronUp } from 'lucide-react';
import { Button, Card, CardSkeletons, cx, EmptyState, Field, fieldClass, InlineError, Notice, Pill, type PillTone } from '@rizqim/ui';
import {
  CLIENT_ERROR_APPS,
  EMPTY_CLIENT_ERROR_FILTERS,
  useClientError,
  useClientErrorAction,
  useClientErrors,
  type ClientErrorAction,
  type ClientErrorFilters,
  type ClientErrorGroup,
  type ClientErrorSample,
  type ClientErrorStatus,
  type ClientErrorStatusFilter,
} from '@/lib/api/monitoring';
import { isMessageKey, type Translate } from '@/i18n';
import { errorText } from '@/lib/errors';
import { when } from '@/lib/format';
import { CHIP, chipTone } from '../chip';
import { useCan } from '../AuthProvider';
import { useT } from '../I18nProvider';
import { elapsed, monitoringError } from './words';

const STATUS_TONE: Record<ClientErrorStatus, PillTone> = { open: 'warning', resolved: 'success', muted: 'neutral' };
const DONE_KEY = { resolve: 'monitoring_errors_resolved_done', mute: 'monitoring_errors_muted_done', reopen: 'monitoring_errors_reopened_done' } as const;

function appName(app: string, label: string, t: Translate): string {
  const key = `monitoring_errors_app_${app}`;
  return isMessageKey(key) ? t(key) : label;
}

// Ilova xatolari (monitoring.view to read; resolve / mute / reopen need monitoring.manage): the apps' own error reports, grouped. Filters (holat, ilova, matn), cursor paging, the
// latest samples of a group on demand, and resolve / mute / reopen. Samples name a person or a till by id only.
export function ClientErrorsTab() {
  const t = useT();
  const { can } = useCan();
  const manage = can('monitoring.manage');
  const [filters, setFilters] = useState<ClientErrorFilters>(EMPTY_CLIENT_ERROR_FILTERS);
  const [draft, setDraft] = useState('');
  const errors = useClientErrors(filters);
  const action = useClientErrorAction();
  const [notice, setNotice] = useState<string | null>(null);
  const [failure, setFailure] = useState<string | null>(null);

  const rows = errors.data?.pages.flatMap((page) => page.data) ?? [];
  const counts = errors.data?.pages[0]?.counts;
  const states: Array<{ id: ClientErrorStatusFilter; label: string }> = [
    { id: 'open', label: t('monitoring_errors_f_open', { n: counts?.open ?? 0 }) },
    { id: 'resolved', label: t('monitoring_errors_f_resolved', { n: counts?.resolved ?? 0 }) },
    { id: 'muted', label: t('monitoring_errors_f_muted', { n: counts?.muted ?? 0 }) },
    { id: 'all', label: t('monitoring_errors_f_all') },
  ];

  function search(event: FormEvent) {
    event.preventDefault();
    setFilters((previous) => ({ ...previous, q: draft.trim() }));
  }

  function change(group: ClientErrorGroup, type: ClientErrorAction) {
    setNotice(null);
    setFailure(null);
    action.mutate(
      { id: group.id, action: type },
      {
        onSuccess: () => setNotice(t(DONE_KEY[type])),
        onError: (problem) => setFailure(monitoringError(problem, t)),
      },
    );
  }

  return (
    <div className="flex flex-col gap-4">
      <Notice message={notice} />
      {failure && (
        <p role="alert" className="text-footnote font-bold text-danger-soft-fg">
          {failure}
        </p>
      )}
      <div className="flex flex-wrap items-end gap-3">
        <div role="group" aria-label={t('monitoring_errors_filtersLabel')} className="mb-4 flex min-w-0 flex-wrap gap-2">
          {states.map((state) => (
            <button
              key={state.id}
              type="button"
              aria-pressed={filters.status === state.id}
              onClick={() => setFilters((previous) => ({ ...previous, status: state.id }))}
              className={cx(CHIP, chipTone(filters.status === state.id))}
            >
              {state.label}
            </button>
          ))}
        </div>
        <Field label={t('monitoring_errors_app')} className="mb-4 w-full sm:w-56">
          {(control) => (
            <select {...control} value={filters.app} onChange={(event) => setFilters((previous) => ({ ...previous, app: event.target.value }))} className={fieldClass}>
              <option value="">{t('monitoring_errors_appAll')}</option>
              {CLIENT_ERROR_APPS.map((app) => (
                <option key={app} value={app}>
                  {appName(app, app, t)}
                </option>
              ))}
            </select>
          )}
        </Field>
        <form onSubmit={search} className="mb-4 flex w-full items-end gap-2 sm:w-80" role="search">
          <Field label={t('monitoring_errors_search')} className="min-w-0 flex-1">
            {(control) => <input {...control} type="search" maxLength={100} value={draft} placeholder={t('monitoring_errors_searchPlaceholder')} onChange={(event) => setDraft(event.target.value)} className={fieldClass} />}
          </Field>
          <Button type="submit" variant="secondary">
            {t('monitoring_errors_searchButton')}
          </Button>
        </form>
        {filters.status === 'all' && draft.trim() !== '' && (
          <p role="status" className="mb-4 w-full text-footnote text-fg-muted">
            {t('monitoring_errors_searchNeedsStatus')}
          </p>
        )}
      </div>

      {errors.isError ? (
        <InlineError title={t('monitoring_errors_loadError')} message={errorText(errors.error, t)} retryLabel={t('retry')} retrying={errors.isFetching} onRetry={() => void errors.refetch()} />
      ) : !errors.isSuccess ? (
        <CardSkeletons count={3} lines={2} label={t('loading')} />
      ) : rows.length === 0 ? (
        filters.status === 'open' && !filters.app && !filters.q ? (
          <EmptyState icon={CheckCircle2} title={t('monitoring_errors_emptyOpen')} text={t('monitoring_errors_emptyOpenText')} />
        ) : (
          <EmptyState icon={Bug} title={t('monitoring_errors_emptyOther')} text={t('monitoring_errors_emptyOtherText')} />
        )
      ) : (
        <div className="flex max-w-4xl flex-col gap-3">
          <ul aria-label={t('monitoring_errors_listLabel')} className="flex flex-col gap-3">
            {rows.map((group) => (
              <ErrorCard key={group.id} group={group} busy={action.isPending && action.variables?.id === group.id} manage={manage} onAction={(type) => change(group, type)} />
            ))}
          </ul>
          {errors.hasNextPage && (
            <Button variant="secondary" loading={errors.isFetchingNextPage} onClick={() => void errors.fetchNextPage()}>
              {t('monitoring_loadMore')}
            </Button>
          )}
        </div>
      )}
    </div>
  );
}

function ErrorCard({ group, busy, manage, onAction }: { group: ClientErrorGroup; busy: boolean; manage: boolean; onAction: (type: ClientErrorAction) => void }) {
  const t = useT();
  const [open, setOpen] = useState(false);
  const title = group.type || group.message;
  return (
    <li>
      <Card className="flex flex-col gap-2" padded>
        <div className="flex flex-wrap items-center gap-2">
          <Pill tone={STATUS_TONE[group.status]}>{t(`monitoring_errors_status_${group.status}`)}</Pill>
          <span className="text-footnote text-fg-muted">{appName(group.app, group.app_label, t)}</span>
          {group.anonymous_only && (
            <span title={t('monitoring_errors_anonymousOnlyHint')} className="rounded-control bg-surface-2 px-2 py-0.5 text-caption font-bold text-fg-muted">
              {t('monitoring_errors_anonymousOnly')}
            </span>
          )}
        </div>
        <h3 className="break-words text-body font-bold text-fg">{group.type}</h3>
        {group.message && <p className="break-words text-footnote text-fg">{group.message}</p>}
        <ul className="flex flex-col gap-0.5 text-footnote text-fg-muted">
          <li>{t('monitoring_errors_counts', { total: group.total, day: group.last_24h })}</li>
          <li>{t('monitoring_errors_firstSeen', { time: when(group.first_seen_at) })}</li>
          <li>
            {t('monitoring_errors_lastSeen', { time: when(group.last_seen_at) })} ({t('monitoring_ago', { span: elapsed(group.last_seen_at, t) })})
          </li>
          {group.last_release && <li>{t('monitoring_errors_release', { release: group.last_release })}</li>}
          {group.resolved && <li>{t('monitoring_errors_resolvedBy', { name: group.resolved.by?.name ?? '—', time: when(group.resolved.at) })}</li>}
        </ul>
        <Button variant="ghost" icon={open ? ChevronUp : ChevronDown} aria-expanded={open} onClick={() => setOpen((value) => !value)} className="self-start">
          {open ? t('monitoring_errors_hideDetails') : t('monitoring_errors_details')}
        </Button>
        {open && <Samples id={group.id} />}
        <div className="flex flex-wrap gap-2 pt-1">
          {manage && group.status === 'open' && (
            <>
              <Button variant="primary" loading={busy} aria-label={t('monitoring_errors_resolveLabel', { title })} onClick={() => onAction('resolve')}>
                {t('monitoring_errors_resolve')}
              </Button>
              <Button variant="secondary" disabled={busy} aria-label={t('monitoring_errors_muteLabel', { title })} onClick={() => onAction('mute')}>
                {t('monitoring_errors_mute')}
              </Button>
            </>
          )}
          {manage && group.status === 'resolved' && (
            <Button variant="secondary" loading={busy} aria-label={t('monitoring_errors_reopenLabel', { title })} onClick={() => onAction('reopen')}>
              {t('monitoring_errors_reopen')}
            </Button>
          )}
          {manage && group.status === 'muted' && (
            <>
              <Button variant="primary" loading={busy} aria-label={t('monitoring_errors_resolveLabel', { title })} onClick={() => onAction('resolve')}>
                {t('monitoring_errors_resolve')}
              </Button>
              <Button variant="secondary" disabled={busy} aria-label={t('monitoring_errors_reopenLabel', { title })} onClick={() => onAction('reopen')}>
                {t('monitoring_errors_reopen')}
              </Button>
            </>
          )}
        </div>
      </Card>
    </li>
  );
}

function contextText(context: Record<string, unknown> | null): string {
  if (!context) return '';
  return Object.entries(context)
    .map(([key, value]) => `${key}: ${typeof value === 'object' ? JSON.stringify(value) : String(value)}`)
    .join(', ');
}

function Samples({ id }: { id: number }) {
  const t = useT();
  const detail = useClientError(id);
  if (detail.isError) {
    return <InlineError title={t('monitoring_errors_detailError')} message={errorText(detail.error, t)} retryLabel={t('retry')} retrying={detail.isFetching} onRetry={() => void detail.refetch()} />;
  }
  if (!detail.isSuccess) return <CardSkeletons count={1} lines={3} label={t('loading')} />;
  if (detail.data.samples.length === 0) return <p className="text-footnote text-fg-muted">{t('monitoring_errors_noSamples')}</p>;
  return (
    <ul aria-label={t('monitoring_errors_samplesLabel')} className="flex flex-col gap-3">
      {detail.data.samples.map((sample) => (
        <Sample key={sample.id} sample={sample} />
      ))}
    </ul>
  );
}

function Sample({ sample }: { sample: ClientErrorSample }) {
  const t = useT();
  const context = contextText(sample.context);
  return (
    <li className="flex flex-col gap-1 rounded-control bg-surface-2 p-3 text-footnote text-fg">
      <p className="font-bold">{when(sample.received_at)}</p>
      <ul className="flex flex-col gap-0.5 text-fg-muted">
        {sample.release && <li>{t('monitoring_errors_release', { release: sample.release })}</li>}
        {sample.platform && <li>{t('monitoring_errors_samplePlatform', { platform: sample.platform })}</li>}
        {sample.path && <li className="break-all">{t('monitoring_errors_samplePath', { path: sample.path })}</li>}
        {sample.store && <li>{t('monitoring_errors_sampleStore', { name: sample.store.name ?? `#${sample.store.id}` })}</li>}
        {sample.user_id !== null && <li>{t('monitoring_errors_sampleUser', { id: sample.user_id })}</li>}
        {sample.device_id !== null && <li>{t('monitoring_errors_sampleDevice', { id: sample.device_id })}</li>}
        {context && <li className="break-words">{t('monitoring_errors_sampleContext', { context })}</li>}
      </ul>
      {sample.stack && (
        <pre aria-label={t('monitoring_errors_stack')} className="max-h-60 overflow-auto whitespace-pre-wrap break-all rounded-control bg-surface p-2 font-mono text-caption text-fg">
          {sample.stack}
        </pre>
      )}
    </li>
  );
}
