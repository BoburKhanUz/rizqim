'use client';

import { useEffect, useState } from 'react';
import { ChevronRight, FileClock, Receipt, Search, ShieldCheck, Store as StoreIcon } from 'lucide-react';
import { Button, Card, CardSkeletons, cx, EmptyState, Field, fieldClass, InlineError, Notice, Pill, Section, type PillTone } from '@rizqim/ui';
import type { MessageKey } from '@/i18n';
import {
  DEFAULT_OFD_RECEIPT_FILTERS,
  DEFAULT_OFD_SALE_FILTERS,
  DEFAULT_OFD_STORE_FILTERS,
  OFD_ROW_STATUSES,
  useCheckOfdStore,
  useConfirmOfdKomitent,
  useOfdDailyReports,
  useOfdOverview,
  useOfdReceipts,
  refusalProblems,
  useManualRefundOfdSale,
  useOfdSales,
  useOfdStore,
  useOfdStores,
  useRebuildOfdSale,
  useRetryOfdReceipt,
  useSwitchOfdStore,
  type KomitentStatus,
  type OfdReceiptFilters,
  type OfdReceiptRow,
  type OfdSaleFilters,
  type OfdSaleRow,
  type OfdStoreCard,
  type OfdStoreFilters,
  type OfdStoreRow,
  type OfdTerminal,
} from '@/lib/api/ofd';
import { errorText, fieldError } from '@/lib/errors';
import { when } from '@/lib/format';
import { useCan } from '../AuthProvider';
import { useT } from '../I18nProvider';
import { day, money } from './posModel';
import { BackButton, Chip, ChipRow, Facts, ListState, Pager, ReasonDialog } from './PosParts';

// OFD marketpleys (F to'lqini, D qadami; docs/OPERATIONS.md 43-bo'lim): RIZQIM's own receipts of online marketplace orders.
// Five views: the platform's state with its VFMs, the stores' readiness (the per-store switch, the komitent confirmation and
// the live check), the send journal with "Qayta yuborish", the sales whose receipt is stuck with "Qayta tuzib yuborish", and
// the daily reports. Reading needs devices.view; every write needs stores.manage, a reason and the step-up. The API never
// sends the signed document or a customer's phone, so none can be shown here.

const VIEWS = ['overview', 'stores', 'receipts', 'sales', 'reports'] as const;
type View = (typeof VIEWS)[number];

const KOMITENT_LABEL: Record<'registered' | 'manual' | 'missing' | 'unchecked', MessageKey> = {
  registered: 'ofd_kom_registered',
  manual: 'ofd_kom_manual',
  missing: 'ofd_kom_missing',
  unchecked: 'ofd_kom_unchecked',
};
const KOMITENT_TONE: Record<'registered' | 'manual' | 'missing' | 'unchecked', PillTone> = { registered: 'success', manual: 'info', missing: 'danger', unchecked: 'neutral' };
const komitentKey = (status: KomitentStatus) => status ?? 'unchecked';

const ROW_LABEL: Record<string, MessageKey> = { allocated: 'ofd_row_allocated', accepted: 'ofd_row_accepted', rejected: 'ofd_row_rejected', replaced: 'ofd_row_replaced' };
const ROW_TONE: Record<string, PillTone> = { allocated: 'warning', accepted: 'success', rejected: 'danger', replaced: 'neutral' };
const RECEIPT_STATUS_LABEL: Record<string, MessageKey> = { pending: 'ofd_receiptStatus_pending', failed: 'ofd_receiptStatus_failed', issued: 'ofd_receiptStatus_issued' };
const ENV_LABEL: Record<string, MessageKey> = { emulator: 'ofd_env_emulator', test: 'ofd_env_test', production: 'ofd_env_production' };
const TERMINAL_LABEL: Record<OfdTerminal['status'], MessageKey> = { active: 'ofd_term_active', standby: 'ofd_term_standby', retired: 'ofd_term_retired' };
const TERMINAL_TONE: Record<OfdTerminal['status'], PillTone> = { active: 'success', standby: 'info', retired: 'neutral' };
const CHECK_LABEL: Record<string, MessageKey> = { ok: 'ofd_check_ok', warning: 'ofd_check_warning', not_checked: 'ofd_check_not_checked' };
const CHECK_TONE: Record<string, PillTone> = { ok: 'success', warning: 'warning', not_checked: 'neutral' };
const REPORT_LABEL: Record<string, MessageKey> = { pending: 'ofd_report_pending', accepted: 'ofd_report_accepted', failed: 'ofd_report_failed' };
const REPORT_TONE: Record<string, PillTone> = { pending: 'warning', accepted: 'success', failed: 'danger' };

const envText = (environment: string, t: (key: MessageKey) => string) => {
  const key = ENV_LABEL[environment];
  return key ? t(key) : environment;
};
const kindLabel = (row: Pick<OfdReceiptRow, 'kind' | 'is_refund'>): MessageKey => (row.kind === 1 ? 'ofd_kind_advance' : row.kind === 2 ? 'ofd_kind_credit' : row.is_refund ? 'ofd_kind_refund' : 'ofd_kind_sale');

export function OfdTab() {
  const t = useT();
  const [view, setView] = useState<View>('overview');
  const [store, setStore] = useState<number | null>(null);
  // From a stuck sale or a store row to the journal of that store
  const [journalStore, setJournalStore] = useState('');

  return (
    <div className="flex max-w-5xl flex-col gap-3">
      <p className="text-footnote text-fg-muted">{t('ofd_intro')}</p>
      <ChipRow label={t('ofd_views')}>
        {VIEWS.map((id) => (
          <Chip
            key={id}
            on={view === id}
            onClick={() => {
              setView(id);
              setStore(null);
              if (id !== 'receipts') setJournalStore('');
            }}
          >
            {t(`ofd_view_${id}`)}
          </Chip>
        ))}
      </ChipRow>
      {view === 'overview' && <OverviewView />}
      {view === 'stores' &&
        (store === null ? (
          <StoresView onSelect={setStore} />
        ) : (
          <StoreCardView
            id={store}
            onBack={() => setStore(null)}
            onOpenJournal={() => {
              setJournalStore(String(store));
              setStore(null);
              setView('receipts');
            }}
          />
        ))}
      {view === 'receipts' && <ReceiptsView key={journalStore} storeId={journalStore} />}
      {view === 'sales' && <SalesView />}
      {view === 'reports' && <ReportsView />}
    </div>
  );
}

// --- Umumiy holat -------------------------------------------------------------------------------------------------------------

function OverviewView() {
  const t = useT();
  const overview = useOfdOverview();
  if (overview.isError) return <InlineError title={t('ofd_loadError')} message={errorText(overview.error, t)} retryLabel={t('retry')} retrying={overview.isFetching} onRetry={() => void overview.refetch()} />;
  if (!overview.data) return <CardSkeletons count={3} lines={3} label={t('loading')} />;
  const data = overview.data;

  return (
    <div className="flex flex-col gap-4">
      <Card className="flex flex-col gap-3">
        <div className="flex flex-wrap items-center gap-2">
          <Pill tone={data.enabled ? 'success' : 'neutral'}>{data.enabled ? t('ofd_masterOn') : t('ofd_masterOff')}</Pill>
          <Pill tone={data.problems.length === 0 ? 'success' : 'danger'}>{data.problems.length === 0 ? t('ofd_ready') : t('ofd_notReady')}</Pill>
        </div>
        {!data.enabled && <p className="text-footnote text-fg-muted">{t('ofd_masterOffText')}</p>}
        <Facts
          rows={[
            [t('ofd_environment'), envText(data.environment, t)],
            [t('ofd_commissionerTin'), data.commissioner_tin ?? t('ofd_commissionerTinMissing')],
            [t('ofd_storesOn'), String(data.stores.enabled)],
            [t('ofd_storesMissing'), String(data.stores.komitent_missing)],
            [t('ofd_lastAccepted'), when(data.receipts.last_accepted_at, t('ofd_none'))],
            [
              t('ofd_lastReport'),
              data.daily_report ? t('ofd_lastReportValue', { date: day(data.daily_report.report_date), status: t(REPORT_LABEL[data.daily_report.status] ?? 'ofd_report_pending') }) : t('ofd_none'),
            ],
          ]}
        />
      </Card>

      {data.problems.length > 0 && (
        <Section title={t('ofd_problems')}>
          <ul aria-label={t('ofd_problems')} className="flex flex-col gap-2">
            {data.problems.map((problem) => (
              <li key={problem.code} role="note" className="break-words rounded-card bg-danger-soft px-4 py-3 text-footnote font-bold text-danger-soft-fg">
                {problem.text}
              </li>
            ))}
          </ul>
        </Section>
      )}

      <Section title={t('ofd_counts')}>
        <dl aria-label={t('ofd_counts')} className="grid grid-cols-2 gap-2 lg:grid-cols-4">
          {(
            [
              ['ofd_countPending', data.receipts.pending, 'warning'],
              ['ofd_countFailed', data.receipts.failed, 'danger'],
              ['ofd_countUncertain', data.receipts.uncertain, 'danger'],
              ['ofd_countBlocked', data.receipts.blocked, 'warning'],
              ['ofd_countManualRefunds', data.receipts.manual_refunds, 'warning'],
            ] as const
          ).map(([label, count, tone]) => (
            <Card key={label} className="flex flex-col gap-1">
              <dt className="text-footnote font-bold text-fg-muted">{t(label)}</dt>
              <dd>
                <Pill tone={count > 0 ? tone : 'neutral'}>{count}</Pill>
              </dd>
            </Card>
          ))}
        </dl>
      </Section>

      <Section title={t('ofd_terminals')}>
        {data.terminals.length === 0 ? (
          <EmptyState icon={ShieldCheck} title={t('ofd_terminalsEmpty')} text={t('ofd_terminalsEmptyText')} />
        ) : (
          <ul aria-label={t('ofd_terminals')} className="flex flex-col gap-2">
            {data.terminals.map((terminal) => (
              <TerminalCard key={`${terminal.environment}:${terminal.terminal_id}`} terminal={terminal} />
            ))}
          </ul>
        )}
      </Section>
    </div>
  );
}

function TerminalCard({ terminal }: { terminal: OfdTerminal }) {
  const t = useT();
  // Not valid although days are left: the certificate has not started yet
  const notYet = !terminal.valid && terminal.days_left > 0;
  const validity = terminal.valid
    ? t('ofd_term_daysLeft', { date: day(terminal.not_after), days: terminal.days_left })
    : notYet
      ? t('ofd_term_notYet', { date: day(terminal.not_before) })
      : t('ofd_term_expired', { date: day(terminal.not_after) });
  const validityTone: PillTone = !terminal.valid ? 'danger' : terminal.days_left <= 7 ? 'danger' : terminal.days_left <= 30 ? 'warning' : 'success';

  return (
    <li>
      <Card className="flex flex-col gap-3">
        <div className="flex flex-wrap items-center gap-2">
          <h3 className="break-all text-body font-bold text-fg">VFM {terminal.terminal_id}</h3>
          <Pill tone={TERMINAL_TONE[terminal.status]}>{t(TERMINAL_LABEL[terminal.status])}</Pill>
          {terminal.current && <Pill tone="info">{t('ofd_term_current')}</Pill>}
          <Pill tone={validityTone}>{validity}</Pill>
        </div>
        {terminal.signature_rejected_at && (
          <p role="note" className="rounded-control bg-danger-soft px-3 py-2 text-footnote font-bold text-danger-soft-fg">
            {t('ofd_term_signatureRejected', { at: when(terminal.signature_rejected_at) })}
          </p>
        )}
        <Facts
          rows={[
            [t('ofd_environment'), envText(terminal.environment, t)],
            [t('ofd_term_lastSeq'), String(terminal.last_receipt_seq)],
            [t('ofd_term_open'), terminal.open_receipts > 0 && terminal.status === 'retired' ? t('ofd_term_openKeepKey', { count: terminal.open_receipts }) : String(terminal.open_receipts)],
            [t('ofd_term_key'), `${terminal.key_name}.key`],
            [t('ofd_term_activated'), when(terminal.activated_at)],
            ...(terminal.retired_at ? ([[t('ofd_term_retiredAt'), when(terminal.retired_at)]] as const) : []),
            [t('ofd_term_fingerprint'), <span key="fp" className="break-all font-mono text-footnote">{terminal.fingerprint}</span>],
          ]}
        />
      </Card>
    </li>
  );
}

// --- Ovqatxonalar -------------------------------------------------------------------------------------------------------------

function useDebounced(value: string, apply: (value: string) => void) {
  useEffect(() => {
    const timer = setTimeout(() => apply(value), 300);
    return () => clearTimeout(timer);
    // `apply` is a fresh closure each render; only the typed text restarts the timer
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [value]);
}

function StoresView({ onSelect }: { onSelect: (id: number) => void }) {
  const t = useT();
  const [filters, setFilters] = useState<OfdStoreFilters>(DEFAULT_OFD_STORE_FILTERS);
  const [search, setSearch] = useState('');
  useDebounced(search, (value) => {
    const q = value.trim().length >= 2 ? value.trim() : '';
    setFilters((previous) => (previous.q === q ? previous : { ...previous, q, page: 1 }));
  });
  const stores = useOfdStores(filters);
  const page = stores.data;

  return (
    <div className="flex flex-col gap-3">
      <ChipRow label={t('ofd_scope')}>
        {(['rollout', 'enabled', 'all'] as const).map((scope) => (
          <Chip key={scope} on={filters.scope === scope} onClick={() => setFilters((previous) => ({ ...previous, scope, page: 1 }))}>
            {t(`ofd_scope_${scope}`)}
          </Chip>
        ))}
      </ChipRow>
      <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
        <Field label={t('ofd_storeSearch')}>
          {(control) => (
            <div className="relative">
              <Search aria-hidden="true" className="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-fg-muted" />
              <input {...control} type="search" value={search} onChange={(event) => setSearch(event.target.value)} className={cx(fieldClass, 'pl-9')} />
            </div>
          )}
        </Field>
      </div>
      <ListState
        loading={!page}
        error={stores.isError ? stores.error : null}
        fetching={stores.isFetching}
        onRetry={() => void stores.refetch()}
        empty={page?.data.length === 0}
        emptyTitle={t('ofd_storesEmpty')}
        emptyText={t('ofd_storesEmptyText')}
        icon={StoreIcon}
        errorTitle={t('ofd_loadError')}
      >
        <p className="text-footnote text-fg-muted" aria-live="polite">
          {t('pos_total', { count: page?.total ?? 0 })}
        </p>
        <ul aria-label={t('ofd_storesList')} className="flex flex-col gap-2">
          {page?.data.map((row) => <StoreListRow key={row.id} row={row} onSelect={() => onSelect(row.id)} />)}
        </ul>
        {page && <Pager page={page.current_page} lastPage={page.last_page} onPage={(next) => setFilters((previous) => ({ ...previous, page: next }))} />}
      </ListState>
    </div>
  );
}

function StoreListRow({ row, onSelect }: { row: OfdStoreRow; onSelect: () => void }) {
  const t = useT();
  const komitent = komitentKey(row.komitent.status);
  return (
    <li>
      <Card padded={false}>
        <button
          type="button"
          onClick={onSelect}
          aria-label={t('ofd_openStore', { store: row.name })}
          className="flex min-h-14 w-full items-center gap-3 rounded-card p-3 text-left hover:bg-surface-2 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
        >
          <span className="flex min-w-0 flex-1 flex-col gap-1.5">
            <span className="flex flex-wrap items-center gap-2">
              <span className="break-words text-body font-bold text-fg">{row.name}</span>
              <Pill tone={row.enabled ? 'success' : 'neutral'}>{row.enabled ? t('ofd_on') : t('ofd_off')}</Pill>
              <Pill tone={KOMITENT_TONE[komitent]}>{t(KOMITENT_LABEL[komitent])}</Pill>
              {row.komitent_id === null && <Pill tone="danger">{t('ofd_noTin')}</Pill>}
              {!row.fiscal_enabled && <Pill tone="warning">{t('ofd_fiscalOff')}</Pill>}
            </span>
            <span className="flex flex-wrap gap-x-3 gap-y-1 text-footnote text-fg-muted">
              <span>{row.ready ? t('ofd_storeReady') : t('ofd_storeNotReady')}</span>
              {row.komitent_id && <span>{row.komitent_id}</span>}
              {row.komitent.checked_at && <span>{when(row.komitent.checked_at)}</span>}
            </span>
          </span>
          <ChevronRight aria-hidden="true" className="size-5 shrink-0 text-fg-muted" />
        </button>
      </Card>
    </li>
  );
}

type StoreAction = 'on' | 'off' | 'confirm' | 'withdraw';

function StoreCardView({ id, onBack, onOpenJournal }: { id: number; onBack: () => void; onOpenJournal: () => void }) {
  const t = useT();
  const { can } = useCan();
  const card = useOfdStore(id);
  const check = useCheckOfdStore();
  const flip = useSwitchOfdStore();
  const komitent = useConfirmOfdKomitent();
  const [action, setAction] = useState<StoreAction | null>(null);
  const [detail, setDetail] = useState('');
  const [notice, setNotice] = useState<string | null>(null);

  if (card.isError) return <InlineError title={t('ofd_loadError')} message={errorText(card.error, t)} retryLabel={t('retry')} retrying={card.isFetching} onRetry={() => void card.refetch()} />;
  if (!card.data) return <CardSkeletons count={2} lines={4} label={t('loading')} />;
  // The answer of a check is the card itself (the list query refreshes behind it)
  const data: OfdStoreCard = check.data && check.data.store.id === id ? { ...card.data, ...check.data } : card.data;
  const manage = can('stores.manage');
  const komitentState = komitentKey(data.komitent.status);
  const write = action === 'on' || action === 'off' ? flip : komitent;
  const close = () => {
    setAction(null);
    setDetail('');
    flip.reset();
    komitent.reset();
  };
  const done = (result: { message: string }) => {
    close();
    setNotice(result.message);
  };

  return (
    <div className="flex max-w-3xl flex-col gap-4">
      <BackButton onClick={onBack} />
      <Notice message={notice} />
      <Card className="flex flex-col gap-3">
        <div className="flex flex-wrap items-center gap-2">
          <h2 className="break-words text-headline font-bold text-fg">{data.store.name}</h2>
          <Pill tone={data.enabled ? 'success' : 'neutral'}>{data.enabled ? t('ofd_on') : t('ofd_off')}</Pill>
          <Pill tone={data.ready ? 'success' : 'warning'}>{data.ready ? t('ofd_storeReady') : t('ofd_storeNotReady')}</Pill>
          <Pill tone={KOMITENT_TONE[komitentState]}>{t(KOMITENT_LABEL[komitentState])}</Pill>
        </div>
        <Facts
          rows={[
            [t('ofd_komitentId'), data.local.komitent_id ?? t('ofd_noTin')],
            [t('ofd_komitentChecked'), when(data.komitent.checked_at)],
            [t('ofd_komitentDetail'), data.komitent.detail ?? '—'],
            [t('ofd_commissionerTin'), data.commissioner_tin ?? t('ofd_commissionerTinMissing')],
          ]}
        />
        {data.commissioner_tin && data.komitent.status !== 'registered' && <p className="text-footnote text-fg-muted">{t('ofd_registerHint', { tin: data.commissioner_tin })}</p>}
        {!data.local.fiscal_enabled && (
          <p role="note" className="rounded-control bg-warning-soft px-3 py-2 text-footnote text-warning-soft-fg">
            {t('ofd_fiscalOff')}
          </p>
        )}
        {!data.can_enable && (
          <p role="note" className="rounded-control bg-danger-soft px-3 py-2 text-footnote font-bold text-danger-soft-fg">
            {t('ofd_cannotEnable')}
          </p>
        )}
        <div role="group" aria-label={t('pos_actions')} className="flex flex-wrap gap-2">
          {manage &&
            (data.enabled ? (
              <Button variant="secondary" onClick={() => setAction('off')}>
                {t('ofd_switchOff')}
              </Button>
            ) : (
              <Button onClick={() => setAction('on')} disabled={!data.can_enable}>
                {t('ofd_switchOn')}
              </Button>
            ))}
          {manage && (
            <Button
              variant="secondary"
              loading={check.isPending}
              onClick={() => {
                setNotice(null);
                check.mutate(id, { onSuccess: () => setNotice(t('ofd_checkDone')) });
              }}
            >
              {t('ofd_check')}
            </Button>
          )}
          {manage && data.komitent.status !== 'manual' && data.komitent.status !== 'registered' && (
            <Button variant="secondary" onClick={() => setAction('confirm')}>
              {t('ofd_confirmKomitent')}
            </Button>
          )}
          {manage && data.komitent.status !== 'missing' && data.komitent.status !== null && (
            <Button variant="secondary" onClick={() => setAction('withdraw')}>
              {t('ofd_withdrawKomitent')}
            </Button>
          )}
          <Button variant="secondary" onClick={onOpenJournal}>
            {t('ofd_view_receipts')}
          </Button>
        </div>
        {check.isError && <InlineError title={t('ofd_loadError')} message={errorText(check.error, t)} />}
      </Card>

      <Section title={t('ofd_local')}>
        <Card className="flex flex-col gap-2">
          <LocalProblems card={data} />
        </Card>
      </Section>

      <Section title={t('ofd_lastCheck')}>
        <Card className="flex flex-col gap-3">
          {data.last_check === null ? (
            <p className="text-footnote text-fg-muted">{t('ofd_lastCheckNone')}</p>
          ) : (
            <>
              <p className="text-footnote text-fg-muted">{t('ofd_lastCheckAt', { at: when(data.last_check.checked_at) })}</p>
              <div className="flex flex-col gap-1">
                <span className="flex flex-wrap items-center gap-2">
                  <span className="text-body font-bold text-fg">{t('ofd_vat')}</span>
                  <Pill tone={CHECK_TONE[data.last_check.vat.status] ?? 'neutral'}>{t(CHECK_LABEL[data.last_check.vat.status] ?? 'ofd_check_not_checked')}</Pill>
                </span>
                {data.last_check.vat.detail && <span className="break-words text-footnote text-fg">{data.last_check.vat.detail}</span>}
              </div>
              <div className="flex flex-col gap-1">
                <span className="flex flex-wrap items-center gap-2">
                  <span className="text-body font-bold text-fg">{t('ofd_mxikChecked', { count: data.last_check.mxik.checked })}</span>
                  <Pill tone={CHECK_TONE[data.last_check.mxik.status] ?? 'neutral'}>{t(CHECK_LABEL[data.last_check.mxik.status] ?? 'ofd_check_not_checked')}</Pill>
                </span>
                {data.last_check.mxik.detail && <span className="break-words text-footnote text-fg">{data.last_check.mxik.detail}</span>}
                {data.last_check.mxik.problems.length > 0 && (
                  <ul aria-label={t('ofd_mxikChecked', { count: data.last_check.mxik.checked })} className="flex flex-col gap-1">
                    {data.last_check.mxik.problems.map((problem, index) => (
                      <li key={`${problem.mxik}:${problem.package_code ?? ''}:${index}`} className="break-words text-footnote text-fg">
                        {t('ofd_mxikProblemRow', { mxik: problem.mxik, text: problem.text })}
                        {problem.products.length > 0 && <span className="text-fg-muted"> · {problem.products.map((product) => product.name).join(', ')}</span>}
                        {problem.charges.length > 0 && <span className="text-fg-muted"> · {problem.charges.join(', ')}</span>}
                      </li>
                    ))}
                  </ul>
                )}
              </div>
            </>
          )}
        </Card>
      </Section>

      {action && (
        <ReasonDialog
          title={t(action === 'on' ? 'ofd_switchOnTitle' : action === 'off' ? 'ofd_switchOffTitle' : action === 'confirm' ? 'ofd_confirmKomitentTitle' : 'ofd_withdrawKomitentTitle')}
          text={t(action === 'on' ? 'ofd_switchOnText' : action === 'off' ? 'ofd_switchOffText' : action === 'confirm' ? 'ofd_confirmKomitentText' : 'ofd_withdrawKomitentText')}
          submitLabel={t(action === 'on' ? 'ofd_switchOn' : action === 'off' ? 'ofd_switchOff' : 'ofd_confirm')}
          tone={action === 'off' || action === 'withdraw' ? 'danger' : 'primary'}
          busy={write.isPending}
          error={write.error ? errorText(write.error, t) : null}
          reasonError={fieldError(write.error, 'reason')}
          onClose={close}
          onSubmit={(reason) => {
            setNotice(null);
            if (action === 'on' || action === 'off') flip.mutate({ id, enabled: action === 'on', reason }, { onSuccess: done });
            else komitent.mutate({ id, registered: action === 'confirm', reason, ...(detail.trim() ? { detail: detail.trim() } : {}) }, { onSuccess: done });
          }}
        >
          {(action === 'confirm' || action === 'withdraw') && (
            <Field label={t('ofd_komitentNote')}>{(control) => <input {...control} type="text" maxLength={300} value={detail} onChange={(event) => setDetail(event.target.value)} className={fieldClass} />}</Field>
          )}
        </ReasonDialog>
      )}
    </div>
  );
}

function LocalProblems({ card }: { card: OfdStoreCard }) {
  const t = useT();
  const local = card.local;
  const clean = local.products_missing_mxik === 0 && local.products_missing_package === 0 && local.charges_missing_mxik.length === 0 && local.charges_missing_package.length === 0;
  if (clean) return <p className="text-footnote text-fg-muted">{t('ofd_localClean')}</p>;
  return (
    <ul aria-label={t('ofd_local')} className="flex flex-col gap-2 text-body text-fg">
      {local.products_missing_mxik > 0 && (
        <li>
          {t('ofd_localMissingMxik')}: <b>{local.products_missing_mxik}</b>
        </li>
      )}
      {local.products_missing_package > 0 && (
        <li>
          {t('ofd_localMissingPackage')}: <b>{local.products_missing_package}</b>
          {local.products_missing_package_sample.length > 0 && (
            <span className="block break-words text-footnote text-fg-muted">{t('ofd_sampleProducts', { names: local.products_missing_package_sample.map((product) => product.name).join(', ') })}</span>
          )}
        </li>
      )}
      {local.charges_missing_mxik.length > 0 && (
        <li>
          {t('ofd_localChargesMxik')}: {local.charges_missing_mxik.join(', ')}
        </li>
      )}
      {local.charges_missing_package.length > 0 && (
        <li>
          {t('ofd_localChargesPackage')}: {local.charges_missing_package.join(', ')}
        </li>
      )}
    </ul>
  );
}

// --- Cheklar jurnali ----------------------------------------------------------------------------------------------------------

type SendAction = { kind: 'retry'; row: OfdReceiptRow } | { kind: 'rebuild'; paymentId: number; store: string } | { kind: 'manualRefund'; paymentId: number; store: string; amount: string };

function useSendDialog() {
  const retry = useRetryOfdReceipt();
  const rebuild = useRebuildOfdSale();
  const manualRefund = useManualRefundOfdSale();
  const [action, setAction] = useState<SendAction | null>(null);
  const [notice, setNotice] = useState<string | null>(null);
  return { retry, rebuild, manualRefund, action, setAction, notice, setNotice };
}

function SendDialog({ state }: { state: ReturnType<typeof useSendDialog> }) {
  const t = useT();
  const { action, retry, rebuild, manualRefund, setAction, setNotice } = state;
  if (!action) return null;
  const write = action.kind === 'retry' ? retry : action.kind === 'rebuild' ? rebuild : manualRefund;
  const close = () => {
    setAction(null);
    retry.reset();
    rebuild.reset();
    manualRefund.reset();
  };
  const done = (result: { message: string }) => {
    close();
    setNotice(result.message);
  };
  // A rebuild refused as still_blocked says what the store still has to fix
  const problems = refusalProblems(write.error);
  const copy = {
    retry: ['ofd_retryTitle', 'ofd_retryConfirm'],
    rebuild: ['ofd_rebuildTitle', 'ofd_rebuildConfirm'],
    manualRefund: ['ofd_manualRefundTitle', 'ofd_manualRefundConfirm'],
  } as const;
  return (
    <ReasonDialog
      title={t(copy[action.kind][0])}
      text={
        action.kind === 'retry'
          ? t(action.row.uncertain || action.row.may_be_registered ? 'ofd_retryUncertainText' : 'ofd_retryText')
          : action.kind === 'rebuild'
            ? t('ofd_rebuildText')
            : t('ofd_manualRefundText', { store: action.store, amount: money(action.amount) })
      }
      submitLabel={t(copy[action.kind][1])}
      busy={write.isPending}
      error={write.error ? errorText(write.error, t) : null}
      reasonError={fieldError(write.error, 'reason')}
      onClose={close}
      onSubmit={(reason) => {
        setNotice(null);
        if (action.kind === 'retry') retry.mutate({ uuid: action.row.receipt_uuid, reason }, { onSuccess: done });
        else if (action.kind === 'rebuild') rebuild.mutate({ paymentId: action.paymentId, reason }, { onSuccess: done });
        else manualRefund.mutate({ paymentId: action.paymentId, reason }, { onSuccess: done });
      }}
    >
      {problems.length > 0 && (
        <ul aria-label={t('ofd_refusalProblems')} className="flex flex-col gap-1">
          {problems.map((problem) => (
            <li key={problem.code} className="break-words text-footnote font-bold text-danger">
              {problem.text}
            </li>
          ))}
        </ul>
      )}
    </ReasonDialog>
  );
}

function ReceiptsView({ storeId }: { storeId: string }) {
  const t = useT();
  const { can } = useCan();
  const [filters, setFilters] = useState<OfdReceiptFilters>({ ...DEFAULT_OFD_RECEIPT_FILTERS, store_id: storeId });
  const [search, setSearch] = useState('');
  useDebounced(search, (value) => setFilters((previous) => (previous.q === value.trim() ? previous : { ...previous, q: value.trim(), page: 1 })));
  const receipts = useOfdReceipts(filters);
  const send = useSendDialog();
  const page = receipts.data;
  const set = <K extends keyof OfdReceiptFilters>(name: K, value: OfdReceiptFilters[K]) => setFilters((previous) => ({ ...previous, [name]: value, page: name === 'page' ? (value as number) : 1 }));
  const manage = can('stores.manage');

  return (
    <div className="flex flex-col gap-3">
      <ChipRow label={t('ofd_rowStatus')}>
        <Chip on={filters.status === ''} onClick={() => set('status', '')}>
          {t('ofd_row_all')}
        </Chip>
        {OFD_ROW_STATUSES.map((status) => (
          <Chip key={status} on={filters.status === status} onClick={() => set('status', status)}>
            {t(ROW_LABEL[status] ?? 'ofd_row_allocated')}
          </Chip>
        ))}
        <Chip on={filters.uncertain} onClick={() => set('uncertain', !filters.uncertain)}>
          {t('ofd_uncertainOnly')}
        </Chip>
        <Chip on={filters.may_be_registered} onClick={() => set('may_be_registered', !filters.may_be_registered)}>
          {t('ofd_mayBeRegisteredOnly')}
        </Chip>
      </ChipRow>
      <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
        <Field label={t('pos_search')}>
          {(control) => (
            <div className="relative">
              <Search aria-hidden="true" className="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-fg-muted" />
              <input {...control} type="search" value={search} placeholder={t('ofd_receiptSearch')} onChange={(event) => setSearch(event.target.value)} className={cx(fieldClass, 'pl-9')} />
            </div>
          )}
        </Field>
      </div>
      <Notice message={send.notice} />
      <ListState
        loading={!page}
        error={receipts.isError ? receipts.error : null}
        fetching={receipts.isFetching}
        onRetry={() => void receipts.refetch()}
        empty={page?.data.length === 0}
        emptyTitle={t('ofd_receiptsEmpty')}
        emptyText={t('ofd_receiptsEmptyText')}
        icon={Receipt}
        errorTitle={t('ofd_loadError')}
      >
        <p className="text-footnote text-fg-muted" aria-live="polite">
          {t('pos_total', { count: page?.total ?? 0 })}
        </p>
        <ul aria-label={t('ofd_receiptsList')} className="flex flex-col gap-2">
          {page?.data.map((row) => (
            <ReceiptCard
              key={row.id}
              row={row}
              manage={manage}
              onRetry={() => send.setAction({ kind: 'retry', row })}
              onRebuild={() => row.payment_id !== null && send.setAction({ kind: 'rebuild', paymentId: row.payment_id, store: row.store?.name ?? '' })}
            />
          ))}
        </ul>
        {page && <Pager page={page.current_page} lastPage={page.last_page} onPage={(next) => set('page', next)} />}
      </ListState>
      <SendDialog state={send} />
    </div>
  );
}

function ReceiptCard({ row, manage, onRetry, onRebuild }: { row: OfdReceiptRow; manage: boolean; onRetry: () => void; onRebuild: () => void }) {
  const t = useT();
  return (
    <li>
      <Card className="flex flex-col gap-2">
        <div className="flex flex-wrap items-center gap-2">
          <h3 className="break-words text-body font-bold text-fg">{t('ofd_receiptTitle', { store: row.store?.name ?? '—', amount: money(row.amount) })}</h3>
          <Pill tone="neutral">{t(kindLabel(row))}</Pill>
          <Pill tone={ROW_TONE[row.status] ?? 'neutral'}>{t(ROW_LABEL[row.status] ?? 'ofd_row_allocated')}</Pill>
          {row.uncertain && <Pill tone="danger">{t('ofd_uncertain')}</Pill>}
          {!row.uncertain && row.may_be_registered && <Pill tone="danger">{t('ofd_mayBeRegistered')}</Pill>}
          {row.superseded && <Pill tone="neutral">{t('ofd_superseded')}</Pill>}
          {row.status === 'accepted' && row.non_fiscal && <Pill tone="info">{t('ofd_nonFiscal')}</Pill>}
        </div>
        <p className="flex flex-wrap gap-x-3 gap-y-1 text-footnote text-fg-muted">
          <span>{t('ofd_vfmNumber', { vfm: row.terminal_id, seq: row.receipt_seq })}</span>
          {row.order && <span>{t('ofd_order', { code: row.order.short_code ?? `#${row.order.id}` })}</span>}
          {row.receipt_status && <span>{t(RECEIPT_STATUS_LABEL[row.receipt_status] ?? 'ofd_receiptStatus_pending')}</span>}
          <span>{t('ofd_sends', { count: row.sends })}</span>
          {row.last_sent_at && <span>{t('ofd_sentAt', { at: when(row.last_sent_at) })}</span>}
          {row.accepted_at && <span>{t('ofd_acceptedAt', { at: when(row.accepted_at) })}</span>}
        </p>
        {row.error && <p className="whitespace-pre-wrap break-words text-footnote text-fg">{row.error}</p>}
        {row.status !== 'accepted' && row.ofd_code !== null && (
          <p className="break-words text-footnote text-fg-muted">
            {t('ofd_ofdAnswer', { code: row.ofd_code })}
            {row.ofd_message ? ` · ${row.ofd_message}` : ''}
          </p>
        )}
        {(row.fiscal_sign || row.qr_url) && (
          <p className="flex flex-wrap gap-x-3 gap-y-1 text-footnote text-fg">
            {row.fiscal_sign && <span>{t('ofd_sign', { sign: row.fiscal_sign })}</span>}
            {row.qr_url && /^https?:\/\//.test(row.qr_url) && (
              <a href={row.qr_url} target="_blank" rel="noopener noreferrer" className="font-bold text-brand underline">
                {t('ofd_qr')}
              </a>
            )}
          </p>
        )}
        {row.receipt_status === 'failed' && !row.rebuildable && row.rebuild_refusal && !row.superseded && <p className="break-words text-footnote text-fg-muted">{t('ofd_rebuildWhyNot', { reason: row.rebuild_refusal })}</p>}
        {manage && (row.retryable || row.rebuildable) && (
          <div role="group" aria-label={t('pos_actions')} className="flex flex-wrap gap-2">
            {row.retryable && (
              <Button variant="secondary" aria-label={t('ofd_retryFor', { vfm: row.terminal_id, seq: row.receipt_seq })} onClick={onRetry}>
                {t('ofd_retry')}
              </Button>
            )}
            {row.rebuildable && (
              <Button variant="secondary" aria-label={t('ofd_rebuildFor', { store: row.store?.name ?? '' })} onClick={onRebuild}>
                {t('ofd_rebuild')}
              </Button>
            )}
          </div>
        )}
      </Card>
    </li>
  );
}

// --- To'xtab qolgan sotuvlar ----------------------------------------------------------------------------------------------------

function SalesView() {
  const t = useT();
  const { can } = useCan();
  const [filters, setFilters] = useState<OfdSaleFilters>(DEFAULT_OFD_SALE_FILTERS);
  const sales = useOfdSales(filters);
  const send = useSendDialog();
  const page = sales.data;
  const manage = can('stores.manage');

  return (
    <div className="flex flex-col gap-3">
      <p className="text-footnote text-fg-muted">{t(filters.status === 'manual_refund' ? 'ofd_manualRefundIntro' : 'ofd_salesIntro')}</p>
      <ChipRow label={t('ofd_saleStatus')}>
        {(['open', 'blocked', 'failed', 'manual_refund'] as const).map((status) => (
          <Chip key={status} on={filters.status === status} onClick={() => setFilters((previous) => ({ ...previous, status, page: 1 }))}>
            {t(`ofd_sale_${status}`)}
          </Chip>
        ))}
      </ChipRow>
      <Notice message={send.notice} />
      <ListState
        loading={!page}
        error={sales.isError ? sales.error : null}
        fetching={sales.isFetching}
        onRetry={() => void sales.refetch()}
        empty={page?.data.length === 0}
        emptyTitle={t('ofd_salesEmpty')}
        emptyText={t('ofd_salesEmptyText')}
        icon={Receipt}
        errorTitle={t('ofd_loadError')}
      >
        <p className="text-footnote text-fg-muted" aria-live="polite">
          {t('pos_total', { count: page?.total ?? 0 })}
        </p>
        <ul aria-label={t('ofd_salesList')} className="flex flex-col gap-2">
          {page?.data.map((row) => (
            <SaleCard
              key={row.payment_id}
              row={row}
              manage={manage}
              onRebuild={() => send.setAction({ kind: 'rebuild', paymentId: row.payment_id, store: row.store?.name ?? '' })}
              onManualRefund={() => send.setAction({ kind: 'manualRefund', paymentId: row.payment_id, store: row.store?.name ?? '', amount: row.amount })}
            />
          ))}
        </ul>
        {page && <Pager page={page.current_page} lastPage={page.last_page} onPage={(next) => setFilters((previous) => ({ ...previous, page: next }))} />}
      </ListState>
      <SendDialog state={send} />
    </div>
  );
}

function SaleCard({ row, manage, onRebuild, onManualRefund }: { row: OfdSaleRow; manage: boolean; onRebuild: () => void; onManualRefund: () => void }) {
  const t = useT();
  const manual = row.status === 'manual_refund';
  return (
    <li>
      <Card className="flex flex-col gap-2">
        <div className="flex flex-wrap items-center gap-2">
          <h3 className="break-words text-body font-bold text-fg">{t('ofd_receiptTitle', { store: row.store?.name ?? '—', amount: money(row.amount) })}</h3>
          <Pill tone={row.status === 'failed' ? 'danger' : 'warning'}>{t(manual ? 'ofd_sale_manual_refund' : row.status === 'blocked' ? 'ofd_sale_blocked' : 'ofd_sale_failed')}</Pill>
        </div>
        <p className="flex flex-wrap gap-x-3 gap-y-1 text-footnote text-fg-muted">
          {row.order && <span>{t('ofd_order', { code: row.order.short_code ?? `#${row.order.id}` })}</span>}
          <span>{row.provider}</span>
          <span>{t('ofd_paidAt', { at: when(row.paid_at) })}</span>
        </p>
        {row.problems.length > 0 && (
          <ul className="flex flex-col gap-1">
            {row.problems.map((problem) => (
              <li key={problem.code} className="break-words text-footnote text-fg">
                {problem.text}
              </li>
            ))}
          </ul>
        )}
        {manual && <p className="break-words text-footnote text-fg">{t('ofd_manualRefundHint')}</p>}
        {manage && manual && (
          <div role="group" aria-label={t('pos_actions')} className="flex flex-wrap gap-2">
            <Button variant="secondary" aria-label={t('ofd_manualRefundFor', { store: row.store?.name ?? '' })} onClick={onManualRefund}>
              {t('ofd_manualRefund')}
            </Button>
          </div>
        )}
        {!manual && !row.rebuildable && row.rebuild_refusal && <p className="break-words text-footnote text-fg-muted">{t('ofd_rebuildWhyNot', { reason: row.rebuild_refusal })}</p>}
        {manage && !manual && row.rebuildable && (
          <div role="group" aria-label={t('pos_actions')} className="flex flex-wrap gap-2">
            <Button variant="secondary" aria-label={t('ofd_rebuildFor', { store: row.store?.name ?? '' })} onClick={onRebuild}>
              {t('ofd_rebuild')}
            </Button>
          </div>
        )}
      </Card>
    </li>
  );
}

// --- Kunlik hisobotlar ----------------------------------------------------------------------------------------------------------

function ReportsView() {
  const t = useT();
  const [pageNumber, setPageNumber] = useState(1);
  const reports = useOfdDailyReports(pageNumber);
  const page = reports.data;

  return (
    <div className="flex flex-col gap-3">
      <p className="break-words text-footnote text-fg-muted">{t('ofd_reportsHint')}</p>
      <ListState
        loading={!page}
        error={reports.isError ? reports.error : null}
        fetching={reports.isFetching}
        onRetry={() => void reports.refetch()}
        empty={page?.data.length === 0}
        emptyTitle={t('ofd_reportsEmpty')}
        emptyText={t('ofd_reportsEmptyText')}
        icon={FileClock}
        errorTitle={t('ofd_loadError')}
      >
        <ul aria-label={t('ofd_reportsList')} className="flex flex-col gap-2">
          {page?.data.map((row) => (
            <li key={row.id}>
              <Card className="flex flex-col gap-2">
                <div className="flex flex-wrap items-center gap-2">
                  <h3 className="break-all text-body font-bold text-fg">{t('ofd_reportTitle', { date: day(row.report_date), vfm: row.terminal_id })}</h3>
                  <Pill tone={REPORT_TONE[row.status] ?? 'neutral'}>{t(REPORT_LABEL[row.status] ?? 'ofd_report_pending')}</Pill>
                </div>
                <p className="flex flex-wrap gap-x-3 gap-y-1 text-footnote text-fg-muted">
                  <span>{t('ofd_reportReceipts', { count: row.receipts })}</span>
                  <span>{t('ofd_reportSales', { amount: money(row.sales) })}</span>
                  <span>{t('ofd_reportRefunds', { amount: money(row.refunds) })}</span>
                  <span>{t('ofd_reportVat', { amount: money(row.vat) })}</span>
                  <span>{t('ofd_reportAttempts', { count: row.attempts })}</span>
                  {row.sent_at && <span>{t('ofd_sentAt', { at: when(row.sent_at) })}</span>}
                </p>
                {row.status !== 'accepted' && row.ofd_code !== null && (
                  <p className="break-words text-footnote text-fg">
                    {t('ofd_ofdAnswer', { code: row.ofd_code })}
                    {row.ofd_message ? ` · ${row.ofd_message}` : ''}
                  </p>
                )}
              </Card>
            </li>
          ))}
        </ul>
        {page && <Pager page={page.current_page} lastPage={page.last_page} onPage={setPageNumber} />}
      </ListState>
    </div>
  );
}
