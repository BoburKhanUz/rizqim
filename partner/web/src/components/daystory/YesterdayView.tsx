'use client';

import Link from 'next/link';
import { CalendarX, Clock } from 'lucide-react';
import { buttonClasses, Card, CardSkeletons, cx, EmptyState, InlineError, PageHeader, Section } from '@rizqim/ui';
import { getApiErrorMessage } from '@rizqim/staff';
import { useAccess } from '../AuthProvider';
import { useI18n } from '../I18nProvider';
import { addDays, DEFAULT_TIMEZONE, todayIn } from '../reports/period';
import { useBranchScope } from '../shell/BranchScope';
import { useDayStory, type DayStory } from './dayStoryApi';
import { dayInWords } from './dayWords';
import { Difference } from './Difference';
import { coverageText, figureTitle, reasonWords, refundedText, signedAmount, storyMoney } from './storyWords';

// "Kechagi kun" (/reports/yesterday): what yesterday earned, against the same weekday before it, and why it differs.
// `date` is another day, when the address names one. The branch is the one of the top bar.
export function YesterdayView({ date }: { date: string | null }) {
  const { t, language } = useI18n();
  const { branchId } = useBranchScope();
  const zone = useAccess()?.timezone ?? DEFAULT_TIMEZONE;
  const yesterday = date === null || date === addDays(todayIn(zone), -1);
  const query = useDayStory({ ...(date ? { date } : {}), ...(branchId ? { branch_id: branchId } : {}) });
  const day = date ?? query.data?.date ?? null;
  const words = day && dayInWords(day, language);

  return (
    <div className="max-w-2xl">
      <PageHeader title={yesterday || !words ? t('ds_title') : words} subtitle={(yesterday && words) || undefined} />
      {query.data ? (
        <Story story={query.data} />
      ) : query.isError ? (
        <InlineError title={t('loadErrorTitle')} message={getApiErrorMessage(query.error) ?? t('loadErrorText')} retryLabel={t('retry')} retrying={query.isFetching} onRetry={() => void query.refetch()} />
      ) : (
        <CardSkeletons count={2} lines={3} label={t('loading')} />
      )}
    </div>
  );
}

function Story({ story }: { story: DayStory }) {
  const { t, language } = useI18n();
  if (story.state === 'future') return <EmptyState icon={Clock} title={t('ds_future')} />;
  if (story.state === 'open') return <EmptyState icon={Clock} title={t('ds_open')} text={t('ds_openText')} />;
  if (story.state === 'no_sales' || story.value === null) return <EmptyState icon={CalendarX} title={t('ds_noSales')} />;

  const changed = story.direction === 'up' || story.direction === 'down';
  const about = [coverageText(story, language, t), refundedText(story, language, t)].filter((line) => line !== null);
  const notes = [...(story.compared_value === null ? [] : (['ds_knownOnBoth'] as const)), ...(story.holiday ? (['ds_holiday'] as const) : [])];
  const other = story.other === null ? null : signedAmount(story.other, language);

  return (
    <div className="flex flex-col gap-6">
      <Card>
        <p className="text-body font-bold text-fg-muted">{figureTitle(story, t)}</p>
        <p className="mb-1 text-display font-extrabold text-fg">{storyMoney(story.value, language)}</p>
        {about.map((line) => (
          <p key={line} className="mb-2 text-body text-fg-muted">
            {line}
          </p>
        ))}
        {story.state === 'compared' ? (
          <p>
            <Difference story={story} />
          </p>
        ) : (
          <p className="text-body text-fg-muted">{story.state === 'base_open' && story.base_date ? t('ds_baseOpen', { day: dayInWords(story.base_date, language) }) : t('ds_noBase')}</p>
        )}
        {notes.map((note) => (
          <p key={note} className="mt-2 text-body text-fg-muted">
            {t(note)}
          </p>
        ))}
      </Card>

      {changed && (
        <Section title={t(story.direction === 'up' ? 'ds_whyMore' : 'ds_whyLess')}>
          {story.reasons.length === 0 ? (
            <Card>
              <p className="text-body text-fg-muted">{t('ds_noBigReason')}</p>
            </Card>
          ) : (
            <Card padded={false}>
              <ul className="divide-y divide-line">
                {story.reasons.map((reason, index) => {
                  const { title, text } = reasonWords(reason, story, language, t);
                  return <Row key={index} title={title} text={text} amount={signedAmount(reason.amount, language)} />;
                })}
                {other && <Row title={t('ds_other')} amount={other} />}
              </ul>
            </Card>
          )}
        </Section>
      )}

      <Link href={`/reports?day=${story.date}`} className={buttonClasses({ variant: 'secondary', size: 'lg', fullWidth: true })}>
        {t('ds_full')}
      </Link>
    </div>
  );
}

function Row({ title, text, amount }: { title: string; text?: string; amount: string | null }) {
  return (
    <li className="flex flex-wrap items-start justify-between gap-x-4 gap-y-1 p-4">
      <div className="min-w-0 flex-[1_1_60%]">
        <p className="text-body font-bold wrap-anywhere text-fg">{title}</p>
        {text && <p className="text-body wrap-anywhere text-fg-muted">{text}</p>}
      </div>
      {amount && <p className={cx('shrink-0 text-body font-bold whitespace-nowrap', amount.startsWith('+') ? 'text-success-soft-fg' : 'text-danger')}>{amount}</p>}
    </li>
  );
}
