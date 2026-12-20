'use client';

import { Field, cx, fieldClass } from '@rizqim/ui';
import { useI18n } from '../I18nProvider';
import { PERIOD_PRESETS, daysInRange, isDay, resolvePeriod, type DayRange, type PeriodPreset } from './period';

// The longest period the hourly and accounting endpoints accept, both days counted (docs/H_DESIGN.md, 5-6)
export const MAX_RANGE_DAYS = 93;

export interface RangeState {
  preset: PeriodPreset;
  custom: Partial<DayRange>;
}

export type RangeProblem = 'missing' | 'reversed' | 'too_long';

export function rangeProblem(range: DayRange | null): RangeProblem | null {
  if (!range || !isDay(range.from) || !isDay(range.to)) return 'missing';
  const days = daysInRange(range);
  if (days < 1) return 'reversed';
  return days > MAX_RANGE_DAYS ? 'too_long' : null;
}

// The days chosen, and why they cannot be asked (null while the store's today is not known)
export function resolveRange(state: RangeState, storeToday: string | null): { range: DayRange | null; problem: RangeProblem | null } {
  if (!storeToday) return { range: null, problem: null };
  const range = resolvePeriod(state.preset, storeToday, state.custom);
  const problem = rangeProblem(range);
  return { range: problem ? null : range, problem };
}

// A period of at most 93 days: the presets of the sales report and a custom range
export function RangePicker({ state, onChange, problem, storeToday }: { state: RangeState; onChange: (next: RangeState) => void; problem: RangeProblem | null; storeToday: string | null }) {
  const { t } = useI18n();
  const choose = (preset: PeriodPreset) => {
    // "custom" starts from the period that was on screen
    const current = storeToday ? resolvePeriod(state.preset, storeToday, state.custom) : null;
    onChange({ preset, custom: preset === 'custom' && !state.custom.from && current ? current : state.custom });
  };
  return (
    <div className="flex flex-col gap-4 rounded-card border border-line bg-surface p-4">
      <div role="group" aria-label={t('dr_period')} className="flex flex-wrap gap-2">
        {PERIOD_PRESETS.map((preset) => {
          const active = state.preset === preset;
          return (
            <button
              key={preset}
              type="button"
              aria-pressed={active}
              onClick={() => choose(preset)}
              className={cx(
                'min-h-11 cursor-pointer rounded-control border px-4 text-body font-medium transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand',
                active ? 'border-brand bg-brand-soft text-brand-soft-fg' : 'border-line bg-surface-2 text-fg hover:border-brand',
              )}
            >
              {t(`report_p_${preset}` as const)}
            </button>
          );
        })}
      </div>
      {state.preset === 'custom' && (
        <div className="flex flex-wrap items-end gap-3">
          <Field label={t('report_from')}>
            {(props) => <input {...props} type="date" className={cx(fieldClass, 'w-auto')} value={state.custom.from ?? ''} onChange={(event) => onChange({ ...state, custom: { ...state.custom, from: event.target.value } })} />}
          </Field>
          <Field label={t('report_to')}>
            {(props) => <input {...props} type="date" className={cx(fieldClass, 'w-auto')} value={state.custom.to ?? ''} onChange={(event) => onChange({ ...state, custom: { ...state.custom, to: event.target.value } })} />}
          </Field>
        </div>
      )}
      {problem && (
        <p role="alert" className="text-footnote font-bold text-danger-soft-fg">
          {t(`dr_problem_${problem}` as const, { days: MAX_RANGE_DAYS })}
        </p>
      )}
    </div>
  );
}
