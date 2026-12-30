'use client';

import { useState } from 'react';
import { ExternalLink, Inbox, RefreshCw } from 'lucide-react';
import { Button, Card, Dialog, EmptyState, InlineError, Skeleton, formatDateTime, formatMoney, Notice } from '@rizqim/ui';
import {
  FISCAL_RECEIPT_STATUSES,
  FISCAL_RECEIPT_STATUSES_WITH_WITHDRAWN,
  FISCAL_RECEIPT_TYPES,
  isUnansweredDecision,
  MANUAL_FISCAL_PROVIDER,
  readTenderMarks,
  readWaysOut,
  useFiscalReceipt,
  useFiscalReceipts,
  useMarkFiscalReceiptManual,
  useRetryFiscalReceipt,
  type FiscalReceipt,
  type FiscalReceiptsQuery,
  type ManualMarkInput,
} from '@rizqim/staff';
import { useI18n } from '../I18nProvider';
import { errorText, reasonOf } from '../management/errors';
import { useBranchScope } from '../shell/BranchScope';
import { labelFor } from '../reports/format';
import { HistoryFilters, SelectFilter, usableDates, type DateFilter } from '../reports/HistoryFilters';
import { DataTable, Pager, Pill, Td, Th, type Tone } from '../reports/ui';
import { ManualMark } from './ManualMark';
import { ManualMarkForm } from './ManualMarkForm';
import { RebuildStep, type RegimeChange } from './RebuildStep';
import { dataOf, isFinalRefusal, refusalText, resendRefusalText } from './receiptRefusal';
import { Box, RevisionHistory, Row, WhatHappened } from './WhatHappened';

const PER_PAGE = 25;
const STATUS_TONE: Record<string, Tone> = { pending: 'warning', issued: 'success', failed: 'danger', withdrawn: 'neutral' };
const isOpen = (receipt: Pick<FiscalReceipt, 'status'>): boolean => receipt.status === 'pending' || receipt.status === 'failed';

// A receipt's status in words, with "not fiscal" next to it while the driver is a test or demo one, how the last send ended
// (refused, no answer) and whether a person marked it by hand
function StatusPills({ receipt }: { receipt: Pick<FiscalReceipt, 'status' | 'non_fiscal' | 'provider' | 'failure_kind' | 'may_be_registered' | 'can_rebuild' | 'revisions'> & object }) {
  const { t } = useI18n();
  const ways = readWaysOut(receipt);
  return (
    <span className="flex flex-wrap items-center gap-1.5">
      <Pill tone={STATUS_TONE[receipt.status] ?? 'neutral'}>{labelFor(t, 'fiscal_rc_st_', receipt.status)}</Pill>
      {ways?.failureKind && isOpen(receipt) && <Pill tone={ways.failureKind === 'unanswered' ? 'warning' : 'danger'}>{t(`fiscal_rc_kind_${ways.failureKind}`)}</Pill>}
      {ways && receipt.provider === MANUAL_FISCAL_PROVIDER && <Pill tone="info">{t('fiscal_rc_manual')}</Pill>}
      {receipt.non_fiscal && <Pill tone="neutral">{t('fiscal_rc_nonFiscal')}</Pill>}
      {readTenderMarks(receipt).length > 0 && <Pill tone="warning">{t('fiscal_rc_mark')}</Pill>}
    </span>
  );
}

// What the person may do with a receipt that is not registered: send it again (settings.manage), mark it as made on another till
// (pos.refund), put a dish's code right (menu.manage)
export interface ReceiptRights {
  canRetry: boolean;
  canMark?: boolean;
  canEditMenu?: boolean;
  onOpenTab?: (tab: 'readiness' | 'settings') => void;
}

// The fiscal receipts of the store: filters, a table, the receipt with its lines and the ways out of a pending or failed one.
export function ReceiptsPanel(rights: ReceiptRights) {
  const { t, language } = useI18n();
  const { branchId } = useBranchScope();
  const [status, setStatus] = useState('');
  const [type, setType] = useState('');
  const [marked, setMarked] = useState('');
  const [dates, setDates] = useState<DateFilter>({ from: '', to: '' });
  const [page, setPage] = useState(1);
  const [openUuid, setOpenUuid] = useState<string | null>(null);
  const usable = usableDates(dates);
  const query: FiscalReceiptsQuery = {
    ...(branchId ? { branch_id: branchId } : {}),
    ...(status ? { status: status as (typeof FISCAL_RECEIPT_STATUSES_WITH_WITHDRAWN)[number] } : {}),
    ...(type ? { type: type as (typeof FISCAL_RECEIPT_TYPES)[number] } : {}),
    ...(marked ? { tender_changed: true } : {}),
    ...(usable.from ? { from: usable.from } : {}),
    ...(usable.to ? { to: usable.to } : {}),
    page,
    per_page: PER_PAGE,
  };
  const receipts = useFiscalReceipts(query, { enabled: !usable.reversed });
  // The server refuses the `withdrawn` filter until its receipts carry the ways out; once seen it stays offered on an empty page
  const [waysOut, setWaysOut] = useState(false);
  if (!waysOut && receipts.data?.data.some((receipt) => readWaysOut(receipt) !== null)) setWaysOut(true);
  const statuses = waysOut ? FISCAL_RECEIPT_STATUSES_WITH_WITHDRAWN : FISCAL_RECEIPT_STATUSES;
  const reset = <T,>(set: (value: T) => void) => (value: T) => {
    set(value);
    setPage(1);
  };

  return (
    <Card className="flex flex-col gap-3">
      <p className="text-footnote text-fg-muted">{t('fiscal_rc_intro')}</p>
      <HistoryFilters value={dates} reversed={usable.reversed} onChange={reset(setDates)}>
        <SelectFilter label={t('fiscal_rc_status')} allLabel={t('fiscal_rc_all')} value={status} onChange={reset(setStatus)} options={statuses.map((value) => ({ value, label: labelFor(t, 'fiscal_rc_st_', value) }))} />
        <SelectFilter label={t('fiscal_rc_type')} allLabel={t('fiscal_rc_all')} value={type} onChange={reset(setType)} options={FISCAL_RECEIPT_TYPES.map((value) => ({ value, label: labelFor(t, 'fiscal_rc_ty_', value) }))} />
        <SelectFilter label={t('fiscal_rc_markFilter')} allLabel={t('fiscal_rc_all')} value={marked} onChange={reset(setMarked)} options={[{ value: '1', label: t('fiscal_rc_mark') }]} />
      </HistoryFilters>

      {receipts.isError && !receipts.data ? (
        <InlineError title={t('loadErrorTitle')} message={errorText(receipts.error, t)} retryLabel={t('retry')} retrying={receipts.isFetching} onRetry={() => void receipts.refetch()} />
      ) : !receipts.data ? (
        <div role="status" aria-busy="true" className="flex flex-col gap-2">
          {[0, 1, 2, 3].map((n) => (
            <Skeleton key={n} className="h-10 w-full" />
          ))}
        </div>
      ) : receipts.data.data.length === 0 ? (
        <EmptyState icon={Inbox} title={t('fiscal_rc_empty')} text={t('fiscal_rc_emptyText')} />
      ) : (
        <div aria-busy={receipts.isPlaceholderData || undefined} className={receipts.isPlaceholderData ? 'opacity-60 transition-opacity' : undefined}>
          <DataTable caption={t('fiscal_tab_receipts')}>
            <thead>
              <tr>
                <Th>{t('fiscal_rc_colDate')}</Th>
                <Th>{t('fiscal_rc_colType')}</Th>
                <Th>{t('fiscal_rc_colStatus')}</Th>
                <Th>{t('fiscal_rc_colForm')}</Th>
                <Th numeric>{t('fiscal_rc_colTotal')}</Th>
                <Th>{t('fiscal_rc_colSign')}</Th>
                <Th numeric>{t('fiscal_rc_colAttempts')}</Th>
                <Th />
              </tr>
            </thead>
            <tbody>
              {receipts.data.data.map((receipt) => (
                <tr key={receipt.uuid}>
                  <Td className="whitespace-nowrap">{formatDateTime(receipt.created_at, language)}</Td>
                  <Td>{labelFor(t, 'fiscal_rc_ty_', receipt.type)}</Td>
                  <Td>
                    <StatusPills receipt={receipt} />
                  </Td>
                  <Td>{labelFor(t, 'fiscal_rc_form_', receipt.payment_form)}</Td>
                  <Td numeric className="whitespace-nowrap font-bold">
                    {formatMoney(receipt.total, language)}
                  </Td>
                  <Td muted className="font-mono text-footnote break-all">
                    {receipt.fiscal_sign || '—'}
                  </Td>
                  <Td numeric muted>
                    {receipt.attempts}
                  </Td>
                  <Td>
                    <Button variant="secondary" aria-label={t('fiscal_rc_openAria', { date: formatDateTime(receipt.created_at, language), total: formatMoney(receipt.total, language) })} onClick={() => setOpenUuid(receipt.uuid)}>
                      {t('fiscal_rc_open')}
                    </Button>
                  </Td>
                </tr>
              ))}
            </tbody>
          </DataTable>
          <Pager page={receipts.data.current_page || page} lastPage={receipts.data.last_page} total={receipts.data.total} busy={receipts.isFetching} onPage={setPage} />
        </div>
      )}

      {openUuid && <ReceiptDialog uuid={openUuid} {...rights} onClose={() => setOpenUuid(null)} />}
    </Card>
  );
}

type Step = 'card' | 'rebuild' | 'mark';

function ReceiptDialog({ uuid, canRetry, canMark = false, canEditMenu = false, onOpenTab, onClose }: ReceiptRights & { uuid: string; onClose: () => void }) {
  const { t, language } = useI18n();
  const receipt = useFiscalReceipt(uuid);
  const retry = useRetryFiscalReceipt();
  const mark = useMarkFiscalReceiptManual(uuid);
  const [done, setDone] = useState<string | null>(null);
  // Sent again and still not registered: the server's words say why, also why the new data could not be taken
  const [still, setStill] = useState<string | null>(null);
  const [failure, setFailure] = useState<string | null>(null);
  const [chosen, setChosen] = useState<Step>('card');
  const [regimeAsked, setRegimeAsked] = useState<RegimeChange | null>(null);
  // 409 `may_be_registered`: the mark takes a second yes
  const [doubt, setDoubt] = useState(false);
  const data = receipt.data;
  const ways = data ? readWaysOut(data) : null;
  const manualMark = ways?.manualMark ?? null;
  const retryable = data !== undefined && isOpen(data);
  // Registered in the meantime (a lost answer, another person): there is nothing left to do in the other steps
  const step: Step = ways && retryable ? chosen : 'card';
  const markable = ways !== null && retryable && canMark && data?.driver !== 'external';
  const busy = retry.isPending || mark.isPending;

  const open = (next: Step) => {
    setDone(null);
    setStill(null);
    setFailure(null);
    setChosen(next);
  };

  const send = (acceptRegimeChange = false) => {
    setDone(null);
    setStill(null);
    setFailure(null);
    if (!ways) {
      retry.mutate(uuid, { onSuccess: () => setDone(t('fiscal_rc_retried')), onError: (error) => setFailure(errorText(error, t)) });
      return;
    }
    retry.mutate(acceptRegimeChange ? { uuid, acceptRegimeChange } : uuid, {
      onSuccess: ({ receipt: sent, message }) => {
        open('card');
        if (sent.status === 'issued') setDone(t('fiscal_rc_issuedNow'));
        else setStill(message ? t('fiscal_rc_stillNotWhy', { message }) : t('fiscal_rc_stillNot'));
      },
      onError: (error) => {
        const reason = reasonOf(error);
        // Whatever was said, the receipt may be another one by now
        void receipt.refetch();
        if (reason === 'tax_regime_changed') {
          const said = dataOf(error);
          setRegimeAsked({ stored: typeof said.stored === 'string' ? said.stored : null, current: typeof said.current === 'string' ? said.current : null });
          setChosen('rebuild');
        }
        if (isFinalRefusal(reason)) setChosen('card');
        setFailure(isUnansweredDecision(error) ? t('fiscal_rc_lost') : resendRefusalText(error, t, language));
      },
    });
  };

  const markManual = (input: ManualMarkInput) => {
    setDone(null);
    setStill(null);
    setFailure(null);
    mark.mutate(input, {
      onSuccess: () => {
        open('card');
        setDone(t('fiscal_rc_mm_done'));
      },
      onError: (error) => {
        const reason = reasonOf(error);
        if (reason === 'may_be_registered') {
          setDoubt(true);
          return;
        }
        if (isFinalRefusal(reason)) setChosen('card');
        setFailure(isUnansweredDecision(error) ? t('fiscal_rc_mm_lost') : refusalText(error, t, language));
      },
    });
  };

  return (
    <Dialog
      open
      title={t('fiscal_rc_detail')}
      description={data ? `${labelFor(t, 'fiscal_rc_ty_', data.type)} · ${formatDateTime(data.created_at, language)}` : undefined}
      closeLabel={t('mgmt_close')}
      onClose={onClose}
      busy={busy}
      footer={
        // The other steps carry their own buttons under their fields
        step !== 'card' ? undefined : (
          <>
            <Button variant="secondary" onClick={onClose} disabled={busy}>
              {t('mgmt_close')}
            </Button>
            {retryable && canRetry && (
              <Button icon={RefreshCw} onClick={() => (ways?.canRebuild ? open('rebuild') : send())} loading={retry.isPending}>
                {t('fiscal_rc_retry')}
              </Button>
            )}
          </>
        )
      }
    >
      {!data ? (
        receipt.isError ? (
          <InlineError title={t('loadErrorTitle')} message={errorText(receipt.error, t)} retryLabel={t('retry')} retrying={receipt.isFetching} onRetry={() => void receipt.refetch()} />
        ) : (
          <Skeleton className="h-40 w-full" />
        )
      ) : step === 'rebuild' ? (
        <RebuildStep
          uuid={uuid}
          error={data.error}
          regimeAsked={regimeAsked}
          canEditMenu={canEditMenu}
          busy={busy}
          failure={failure}
          onSend={send}
          onBack={() => open('card')}
          onOpenTab={(tab) => {
            onClose();
            onOpenTab?.(tab);
          }}
        />
      ) : step === 'mark' ? (
        <ManualMarkForm receipt={data} busy={busy} doubt={doubt} error={mark.error} failure={failure} onSubmit={markManual} onBack={() => open('card')} />
      ) : (
        <div className="flex flex-col gap-4">
          <Notice message={done} />
          {still && (
            <Box tone="warning" role="status">
              {still}
            </Box>
          )}
          {failure && (
            <p role="alert" className="rounded-control bg-danger-soft px-3 py-2.5 text-footnote font-bold text-danger-soft-fg">
              {failure}
            </p>
          )}
          <div className="flex flex-wrap items-center gap-2">
            <StatusPills receipt={data} />
            <span className="text-headline font-extrabold text-fg">{formatMoney(data.total, language)}</span>
          </div>
          {ways && <WhatHappened receipt={data} ways={ways} />}
          {manualMark && <ManualMark uuid={uuid} mark={manualMark} canSeePhoto={canMark} />}
          {!ways && data.error && (
            <p role="alert" className="rounded-control bg-danger-soft px-3 py-2.5 text-footnote text-danger-soft-fg">
              <span className="font-bold">{t('fiscal_rc_error')}: </span>
              {data.error}
            </p>
          )}
          {readTenderMarks(data).map((mark) => (
            <p key={mark.payment_uuid} role="note" className="rounded-control bg-warning-soft px-3 py-2.5 text-footnote text-warning-soft-fg">
              {t('fiscal_rc_markText', { amount: formatMoney(mark.amount, language), registered: labelFor(t, 'fiscal_rc_form_', mark.registered), paid: labelFor(t, 'fiscal_rc_form_', mark.paid) })}
            </p>
          ))}
          {retryable && <p className="text-footnote text-fg-muted">{canRetry ? t(ways?.canRebuild ? 'fiscal_rc_rebuildHint' : 'fiscal_rc_retryHint') : t('fiscal_rc_retryOwnerOnly')}</p>}
          {markable && (
            <Button variant="secondary" onClick={() => open('mark')} disabled={busy}>
              {t('fiscal_rc_mm_open')}
            </Button>
          )}

          <dl className="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1 text-footnote">
            <Row label={t('fiscal_rc_driver')} value={data.driver} />
            <Row label={t('fiscal_rc_provider')} value={data.provider} />
            <Row label={t('fiscal_rc_regime')} value={data.tax_regime ? labelFor(t, 'fiscal_regime_', data.tax_regime) : null} />
            {!manualMark && (
              <>
                <Row label={t('fiscal_rc_number')} value={data.receipt_number} mono />
                <Row label={t('fiscal_rc_colSign')} value={data.fiscal_sign} mono />
                <Row label={t('fiscal_rc_terminal')} value={data.terminal_id} mono />
              </>
            )}
            <Row label={t('fiscal_rc_vat')} value={formatMoney(data.vat_total, language)} />
            <Row label={t('fiscal_rc_colAttempts')} value={String(data.attempts)} />
            <Row label={t('fiscal_rc_createdAt')} value={formatDateTime(data.created_at, language)} />
            <Row label={t('fiscal_rc_issuedAt')} value={data.issued_at && !manualMark ? formatDateTime(data.issued_at, language) : null} />
            <Row label={t('fiscal_rc_nextAttempt')} value={data.next_attempt_at ? formatDateTime(data.next_attempt_at, language) : null} />
            <Row label={t('fiscal_rc_original')} value={data.original_receipt_uuid ? data.original_receipt_uuid.slice(0, 8).toUpperCase() : null} mono />
          </dl>
          {data.qr_url && (
            <a href={data.qr_url} target="_blank" rel="noopener noreferrer" className="inline-flex min-h-11 items-center gap-2 text-body font-bold text-brand underline">
              <ExternalLink aria-hidden="true" className="size-4" />
              {t('fiscal_rc_qr')}
            </a>
          )}

          <section aria-label={t('fiscal_rc_lines')}>
            <h3 className="mb-1 text-body font-bold text-fg">{t('fiscal_rc_lines')}</h3>
            <DataTable caption={t('fiscal_rc_lines')}>
              <thead>
                <tr>
                  <Th>{t('fiscal_rc_lineName')}</Th>
                  <Th>{t('fiscal_rc_lineMxik')}</Th>
                  <Th numeric>{t('fiscal_rc_lineQty')}</Th>
                  <Th numeric>{t('fiscal_rc_linePrice')}</Th>
                  <Th numeric>{t('fiscal_rc_lineAmount')}</Th>
                  <Th numeric>{t('fiscal_rc_lineVat')}</Th>
                </tr>
              </thead>
              <tbody>
                {data.lines.map((line, index) => (
                  <tr key={`${line.name}-${index}`}>
                    <Td>{line.name}</Td>
                    <Td muted className="font-mono text-footnote">
                      {line.mxik_code}
                    </Td>
                    <Td numeric>{Number(line.quantity)}</Td>
                    <Td numeric className="whitespace-nowrap">
                      {formatMoney(line.unit_price, language)}
                    </Td>
                    <Td numeric className="whitespace-nowrap font-bold">
                      {formatMoney(line.amount, language)}
                    </Td>
                    <Td numeric muted className="whitespace-nowrap">
                      {line.no_vat ? t('fiscal_rc_noVat') : `${Number(line.vat_rate)}% · ${formatMoney(line.vat_amount, language)}`}
                    </Td>
                  </tr>
                ))}
              </tbody>
            </DataTable>
          </section>

          <section aria-label={t('fiscal_rc_payments')}>
            <h3 className="mb-1 text-body font-bold text-fg">{t('fiscal_rc_payments')}</h3>
            <ul className="flex flex-col gap-1 text-body text-fg">
              {data.payments.map((payment, index) => (
                <li key={index} className="flex flex-wrap items-center gap-2">
                  <span>{labelFor(t, 'fiscal_rc_form_', payment.form)}</span>
                  <span className="font-bold">{formatMoney(payment.amount, language)}</span>
                  {payment.prepayment && <Pill tone="info">{t('fiscal_rc_prepayment')}</Pill>}
                  {payment.credit && <Pill tone="warning">{t('fiscal_rc_credit')}</Pill>}
                  {/* P6-16: the bank terminal's transaction (RRN) number and the card's last four digits */}
                  {payment.transaction_id && <span className="font-mono text-footnote text-fg-muted">RRN {payment.transaction_id}</span>}
                  {payment.card_last4 && <span className="font-mono text-footnote text-fg-muted">•••• {payment.card_last4}</span>}
                </li>
              ))}
            </ul>
          </section>
          {ways && <RevisionHistory revisions={ways.revisions} />}
        </div>
      )}
    </Dialog>
  );
}
