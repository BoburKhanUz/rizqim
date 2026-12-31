import { useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { hapticFeedback } from '../lib/telegram';
import { selectionChanged } from '../lib/twa';
import { useVisibleInterval } from '../hooks/useVisibleInterval';
import { track } from '../lib/analytics';
import { catalogTexts } from '../i18n/extra/catalog';
import { realImageUrl } from '../lib/image';
import { PICTURES } from '../pictures';
import { platform } from '../platform';
import { cx } from './ui';
import type { Promo } from '../types';

const SLIDE_INTERVAL_MS = 5000;
// The installed app moves the banner briefly, and nothing in it is laid out again while it moves: cheap phones
const MOTION = {
  telegram: { slide: 'duration-700', dot: 'transition-all duration-300' },
  app: { slide: 'duration-300', dot: 'transition-colors duration-200' },
};

export default function HeroPromoSlider({ promos = [] }: { promos?: Promo[] }) {
  const navigate = useNavigate();
  const t = catalogTexts.use();
  const [activeIndex, setActiveIndex] = useState(0);
  const [touchStart, setTouchStart] = useState<number | null>(null);
  const [touchEnd, setTouchEnd] = useState<number | null>(null);

  const minSwipeDistance = 50;

  const onTouchStart = (e: React.TouchEvent) => {
    setTouchEnd(null);
    setTouchStart(e.targetTouches[0].clientX);
  };

  const onTouchMove = (e: React.TouchEvent) => {
    setTouchEnd(e.targetTouches[0].clientX);
  };

  const onTouchEnd = () => {
    if (!touchStart || !touchEnd) return;
    const distance = touchStart - touchEnd;
    const isLeftSwipe = distance > minSwipeDistance;
    const isRightSwipe = distance < -minSwipeDistance;

    if (isLeftSwipe) {
      hapticFeedback('light');
      setActiveIndex((prev) => (prev + 1) % promos.length);
    } else if (isRightSwipe) {
      hapticFeedback('light');
      setActiveIndex((prev) => (prev - 1 + promos.length) % promos.length);
    }
  };

  // Auto-advance only when there is something to advance to, and not while the page is hidden
  useVisibleInterval(
    () => setActiveIndex((prev) => (prev + 1) % promos.length),
    promos.length > 1 ? SLIDE_INTERVAL_MS : null,
  );

  if (!promos || promos.length === 0) return null;

  const motion = MOTION[platform.kind === 'app' ? 'app' : 'telegram'];
  const openPromo = (banner: Promo) => {
    hapticFeedback('medium');
    track('promo_banner_click', { props: { promo_id: banner.id } });
    if (banner.product_id) {
      navigate(`/store/${banner.store_uuid}?product_id=${banner.product_id}`);
    } else {
      navigate(`/store/${banner.store_uuid}`);
    }
  };

  return (
    <section
      aria-roledescription={t('carousel')}
      aria-label={t('promos')}
      className="flex flex-col"
    >
      <div
        onTouchStart={onTouchStart}
        onTouchMove={onTouchMove}
        onTouchEnd={onTouchEnd}
        className="relative overflow-hidden rounded-photo bg-sun text-on-sun"
      >
        <div
          className={cx('flex min-h-[116px] transition-transform ease-out motion-reduce:transition-none', motion.slide)}
          style={{ transform: `translateX(-${activeIndex * 100}%)` }}
        >
          {promos.map((banner, index) => {
            const isClickable = !!banner.store_uuid;
            const photo = realImageUrl(banner.image_url);
            const content = (
              <>
                <span className="flex min-w-0 flex-1 flex-col items-start justify-center gap-1.5 py-4 pl-5 pr-2 text-left">
                  {isClickable && <span className="text-footnote font-semibold">{t('promo')}</span>}
                  <span className="line-clamp-3 text-title font-extrabold break-words">{banner.title}</span>
                </span>
                {/* The picture is a plate that goes over the edge of the banner; the words never reach it */}
                <span aria-hidden="true" data-testid="promo-drawing" className="relative w-[134px] shrink-0">
                  <img
                    src={photo ?? PICTURES.plate}
                    alt=""
                    decoding="async"
                    className="absolute left-0 top-1/2 size-40 max-w-none -translate-y-1/2 rounded-full object-cover"
                  />
                </span>
              </>
            );
            const slideClass = 'relative flex w-full shrink-0 overflow-hidden';
            const slideLabel = `${index + 1} / ${promos.length}`;
            return isClickable ? (
              <button
                key={banner.id}
                type="button"
                role="group"
                aria-roledescription={t('slide')}
                aria-label={slideLabel}
                aria-hidden={index !== activeIndex || undefined}
                tabIndex={index === activeIndex ? 0 : -1}
                onClick={() => openPromo(banner)}
                className={cx(slideClass, 'cursor-pointer')}
              >
                {content}
              </button>
            ) : (
              <div
                key={banner.id}
                role="group"
                aria-roledescription={t('slide')}
                aria-label={slideLabel}
                aria-hidden={index !== activeIndex || undefined}
                className={slideClass}
              >
                {content}
              </div>
            );
          })}
        </div>
      </div>

      {promos.length > 1 && (
        <div className="-mb-4 flex justify-center">
          {promos.map((_, idx) => (
            <button
              key={idx}
              type="button"
              aria-label={`${t('promo')} ${idx + 1}`}
              aria-current={activeIndex === idx || undefined}
              onClick={() => {
                selectionChanged();
                setActiveIndex(idx);
              }}
              className="flex size-11 cursor-pointer items-center justify-center"
            >
              <span className={cx('h-2 rounded-full', motion.dot, activeIndex === idx ? 'w-6 bg-brand' : 'w-2 bg-fg-subtle')} />
            </button>
          ))}
        </div>
      )}
    </section>
  );
}
