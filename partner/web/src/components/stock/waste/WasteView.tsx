'use client';

import { useState } from 'react';
import { Plus } from 'lucide-react';
import { Button, Card, Notice, PageHeader } from '@rizqim/ui';
import { todayIn, addDays } from '@/lib/storeTime';
import { useAccess } from '../../AuthProvider';
import { useI18n } from '../../I18nProvider';
import { HistoryFilters, usableDates, type DateFilter } from '../../reports/HistoryFilters';
import { DEFAULT_TIMEZONE } from '../../reports/period';
import { StockGate, type StockContext } from '../balances/shared';
import { tooLong } from '../movements/MovementsView';
import { WasteReport } from './WasteReport';
import { WriteoffForm } from './WriteoffForm';
import { WriteoffList } from './WriteoffList';

// /stock/waste "Chiqit": the write-off form, the write-offs of a period and the waste report of one branch
export function WasteView() {
  const { t } = useI18n();
  return (
    <>
      <PageHeader title={t('sc_wasteTitle')} subtitle={t('sc_wasteSubtitle')} />
      <StockGate>{(context) => <Waste key={context.branchId} {...context} />}</StockGate>
    </>
  );
}

function Waste({ branchId, canManage, canAdjust }: StockContext) {
  const { t } = useI18n();
  const today = todayIn(useAccess()?.timezone ?? DEFAULT_TIMEZONE);
  const [dates, setDates] = useState<DateFilter>(() => ({ from: addDays(today, -29), to: today }));
  // The form that is open; `n` makes each opening a new write-off (a new idempotency key)
  const [form, setForm] = useState<{ n: number; open: boolean }>({ n: 0, open: false });
  const [notice, setNotice] = useState<string | null>(null);
  const usable = usableDates(dates);
  const long = tooLong(usable.from, usable.to);
  const period = usable.reversed || long ? null : { branch_id: branchId, ...(usable.from ? { from: usable.from } : {}), ...(usable.to ? { to: usable.to } : {}) };
  const close = () => setForm((current) => ({ ...current, open: false }));

  return (
    <div className="flex flex-col gap-4">
      {canManage && !form.open && (
        <div>
          <Button
            icon={Plus}
            onClick={() => {
              setNotice(null);
              setForm((current) => ({ n: current.n + 1, open: true }));
            }}
          >
            {t('sc_writeoffNew')}
          </Button>
        </div>
      )}
      <Notice message={notice} />
      {form.open && (
        <WriteoffForm
          key={form.n}
          branchId={branchId}
          onClose={close}
          onSaved={(replayed) => {
            close();
            setNotice(t(replayed ? 'sc_replayed' : 'sc_writeoffSaved'));
          }}
        />
      )}
      <Card>
        <HistoryFilters value={dates} reversed={usable.reversed} onChange={setDates}>
          {null}
        </HistoryFilters>
        {long && (
          <p role="alert" className="text-footnote font-bold text-danger-soft-fg">
            {t('stock_tooLong')}
          </p>
        )}
      </Card>
      {period && (
        <>
          <WriteoffList period={period} canVoid={canAdjust} onVoided={(already) => setNotice(t(already ? 'sc_voidAlready' : 'sc_voidDone'))} />
          <WasteReport period={period} />
        </>
      )}
    </div>
  );
}
