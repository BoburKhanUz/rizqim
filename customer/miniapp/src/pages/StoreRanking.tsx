import { CookingPot, List, MapPin, Store as StoreIcon } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { PageHeader } from '../components/ui';
import { useLanguageStore, type TranslationKey } from '../store/languageStore';

// Wave Q1 (e-commerce law): how the list of stores is ordered, in plain words (exactly what the backend does, nothing more).
const RULES: { icon: LucideIcon; title: TranslationKey; body: TranslationKey }[] = [
  { icon: MapPin, title: 'rankingWithLocationTitle', body: 'rankingWithLocation' },
  { icon: List, title: 'rankingWithoutLocationTitle', body: 'rankingWithoutLocation' },
  { icon: StoreIcon, title: 'rankingClosedTitle', body: 'rankingClosed' },
  { icon: CookingPot, title: 'rankingFeedTitle', body: 'rankingFeed' },
];

export default function StoreRanking() {
  const { t } = useLanguageStore();
  return (
    <div data-testid="store-ranking" className="flex flex-col gap-6.5 px-5 pb-6 animate-fade-in">
      <PageHeader back title={t('rankingTitle')} />
      <section className="-mt-2 rounded-panel bg-soft p-5">
        <h2 className="text-title font-extrabold text-fg">{t('rankingNoPaidTitle')}</h2>
        <p className="mt-1.5 text-body leading-[1.47] text-fg">{t('rankingNoPaid')}</p>
      </section>
      <ul className="flex flex-col gap-5.5">
        {RULES.map(({ icon: Icon, title, body }) => (
          <li key={title} className="flex gap-3.5">
            <Icon aria-hidden="true" className="size-6 shrink-0 text-fg" />
            <div className="min-w-0">
              <h2 className="text-item font-bold text-fg">{t(title)}</h2>
              <p className="mt-0.5 text-body leading-[1.47] text-fg-muted">{t(body)}</p>
            </div>
          </li>
        ))}
      </ul>
    </div>
  );
}
