import { cx } from '@rizqim/ui';
import { useI18n } from '../I18nProvider';
import type { DayStory } from './dayStoryApi';
import { comparedText, differenceText } from './storyWords';

// "970 000 so'm kam / o'tgan chorshanbaga nisbatan": the direction is in the words, the colour only repeats it
export function Difference({ story }: { story: DayStory }) {
  const { t, language } = useI18n();
  const text = differenceText(story, language, t);
  if (text === null) return null;
  return (
    <>
      <span className={cx('block text-body font-bold', story.direction === 'up' ? 'text-success-soft-fg' : story.direction === 'down' ? 'text-danger' : 'text-fg')}>{text}</span>
      <span className="block text-body text-fg-muted">{comparedText(story, language)}</span>
    </>
  );
}
