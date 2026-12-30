'use client';

import { useMemo, useState, type ReactNode } from 'react';
import { Info } from 'lucide-react';
import { Field, fieldClass, formatNumber } from '@rizqim/ui';
import { type ReportRange } from '@/lib/api/marketing';
import { useT } from '../I18nProvider';
import { DataTable, Td, Th } from '../metrics/DataTable';
import { money } from './marketingModel';

// Parts the report screens of Marketing share (T4 step 17): the period, the calm "not collecting" state, a figure that may be
// "not counted" (shown as a dash, never 0), and a plain table.

const pad = (value: number) => String(value).padStart(2, '0');
const tashkentDay = (now: Date) => new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Tashkent', year: 'numeric', month: '2-digit', day: '2-digit' }).format(now);

// The last `days` days ending today (Asia/Tashkent), both ends included
export function defaultRange(days = 30, now = new Date()): ReportRange {
  const to = tashkentDay(now);
  const [year, month, day] = to.split('-').map(Number) as [number, number, number];
  const start = new Date(Date.UTC(year, month - 1, day - (days - 1)));
  return { from: `${start.getUTCFullYear()}-${pad(start.getUTCMonth() + 1)}-${pad(start.getUTCDate())}`, to };
}

const DAY = /^\d{4}-\d{2}-\d{2}$/;
export const MAX_DAYS = 366;

// 'order' (from after to), 'long' (more than 366 days) or null
export function rangeProblem({ from, to }: ReportRange): 'order' | 'long' | null {
  if (!DAY.test(from) || !DAY.test(to)) return 'order';
  const span = (Date.parse(`${to}T00:00:00Z`) - Date.parse(`${from}T00:00:00Z`)) / 86_400_000;
  if (span < 0) return 'order';
  return span + 1 > MAX_DAYS ? 'long' : null;
}

export function useReportRange(days = 30) {
  const initial = useMemo(() => defaultRange(days), [days]);
  const [range, setRange] = useState<ReportRange>(initial);
  const problem = rangeProblem(range);
  return { range, setRange, problem, valid: problem === null };
}

export function RangeFields({ range, onChange, problem, children }: { range: ReportRange; onChange: (range: ReportRange) => void; problem: 'order' | 'long' | null; children?: ReactNode }) {
  const t = useT();
  return (
    <div className="flex flex-col gap-1.5">
      <div className="flex flex-wrap items-end gap-3">
        <Field label={t('marketing_rep_from')} className="w-full sm:w-44">
          {(control) => <input {...control} type="date" className={fieldClass} value={range.from} onChange={(event) => onChange({ ...range, from: event.target.value })} />}
        </Field>
        <Field label={t('marketing_rep_to')} className="w-full sm:w-44">
          {(control) => <input {...control} type="date" className={fieldClass} value={range.to} onChange={(event) => onChange({ ...range, to: event.target.value })} />}
        </Field>
        {children}
      </div>
      {problem && (
        <p role="alert" className="text-footnote font-bold text-danger-soft-fg">
          {problem === 'order' ? t('marketing_rep_rangeOrder') : t('marketing_rep_rangeLong')}
        </p>
      )}
    </div>
  );
}

// Attribution / counting is off (production until the privacy policy is out): a calm state, not an error and not real zeros
export function NotCollecting({ message }: { message?: string }) {
  const t = useT();
  return (
    <p role="status" className="flex items-start gap-2 rounded-control bg-warning-soft px-3 py-2.5 text-footnote font-bold text-warning-soft-fg">
      <Info aria-hidden="true" className="mt-0.5 size-4 shrink-0" />
      <span>
        {message ?? t('marketing_rep_notCollecting')}
      </span>
    </p>
  );
}

// A number that is null when it was not counted: a dash with the reason as a hint, never 0
export function Figure({ value, kind = 'number', reason }: { value: string | number | null | undefined; kind?: 'number' | 'money'; reason?: string }) {
  const t = useT();
  if (value === null || value === undefined) {
    return (
      <span title={reason ?? t('marketing_rep_notComputed')} aria-label={reason ?? t('marketing_rep_notComputed')}>
        —
      </span>
    );
  }
  return <>{kind === 'money' ? money(value) : formatNumber(Number(value), 'uz')}</>;
}

export function Tile({ label, children, hint }: { label: string; children: ReactNode; hint?: string }) {
  return (
    <div className="flex flex-col rounded-card border border-line p-3">
      <dt className="text-caption font-bold text-fg-muted">{label}</dt>
      <dd className="text-headline font-bold text-fg tabular-nums">{children}</dd>
      {hint && <p className="text-caption text-fg-muted">{hint}</p>}
    </div>
  );
}

// "name | visits" rows of a landing breakdown
export function CountTable({ caption, head, rows }: { caption: string; head: readonly [string, string]; rows: ReadonlyArray<readonly [string, number]> }) {
  const t = useT();
  return (
    <section aria-label={caption} className="flex flex-col gap-1.5">
      <h3 className="px-1 text-footnote font-bold text-fg-muted">{caption}</h3>
      {rows.length === 0 ? (
        <p className="px-1 text-footnote text-fg-muted">{t('marketing_rep_noRows')}</p>
      ) : (
        <DataTable compact caption={caption}>
          <thead>
            <tr>
              <Th>{head[0]}</Th>
              <Th numeric>{head[1]}</Th>
            </tr>
          </thead>
          <tbody>
            {rows.map(([name, count], index) => (
              <tr key={`${name}-${index}`}>
                <Th row>{name}</Th>
                <Td numeric>{formatNumber(count, 'uz')}</Td>
              </tr>
            ))}
          </tbody>
        </DataTable>
      )}
    </section>
  );
}
