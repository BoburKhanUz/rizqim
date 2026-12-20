import { ArrowDownUp, Ban, Dices, MapPin, Store as StoreIcon } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { Card, PageHeader } from '../components/ui';
import { useLanguageStore, type TranslationKey } from '../store/languageStore';

// Wave Q1 (e-commerce law): how the list of stores is ordered, in plain words (exactly what the backend does, nothing more).
const RULES: { icon: LucideIcon; title: TranslationKey; body: TranslationKey }[] = [
  { icon: MapPin, title: 'rankingWithLocationTitle', body: 'rankingWithLocation' },
  { icon: ArrowDownUp, title: 'rankingWithoutLocationTitle', body: 'rankingWithoutLocation' },
  { icon: Ban, title: 'rankingNoPaidTitle', body: 'rankingNoPaid' },
  { icon: StoreIcon, title: 'rankingClosedTitle', body: 'rankingClosed' },
  { icon: Dices, title: 'rankingFeedTitle', body: 'rankingFeed' },
];

export default function StoreRanking() {
  const { t } = useLanguageStore();
  return (
    <div data-testid="store-ranking" className="flex flex-col gap-4 px-4 pb-4 pt-2 animate-fade-in">
      <PageHeader back title={t('rankingTitle')} />
      <p className="text-body text-fg-muted">{t('rankingIntro')}</p>
      <div className="flex flex-col gap-3">
        {RULES.map(({ icon: Icon, title, body }) => (
          <Card key={title} className="flex flex-col gap-1">
            <h2 className="flex items-center gap-2 text-body font-bold text-fg">
              <Icon aria-hidden="true" className="size-5 shrink-0 text-brand" />
              {t(title)}
            </h2>
            <p className="text-footnote text-fg">{t(body)}</p>
          </Card>
        ))}
      </div>
    </div>
  );
}
