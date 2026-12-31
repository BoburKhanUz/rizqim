import { Link } from 'react-router-dom';
import { useEffect, useMemo, useRef, useState, type RefObject } from 'react';
import { useLanguageStore } from '../store/languageStore';
import { catalogTexts } from '../i18n/extra/catalog';
import { hapticFeedback } from '../lib/telegram';
import { Info, Store } from 'lucide-react';
import { getLocationParams } from '../lib/location';
import OutOfAreaState from '../features/address/OutOfAreaState';
import { NBSP } from '../lib/format';
import { searchStores, STORES_PER_PAGE } from '../lib/marketplace';
import { EmptyState, InlineError, PageHeader } from '../components/ui';
import { ShopButton } from '../components/look';
import { HeaderLine } from '../components/catalog/HeaderLine';
import { SearchField } from '../components/catalog/SearchField';
import { StoreCard } from '../components/catalog/StoreCard';
import { useStorePages } from '../hooks/useMarketplace';
import { useTrackSearch } from '../hooks/useAnalytics';

import { useAddressStore } from '../store/useAddressStore';

// Loads the next page when `target` comes near the screen (infinite scroll). Without IntersectionObserver nothing
// happens here and the "more" button below the list does it.
function useNearScreen(target: RefObject<Element | null>, onNear: () => void, active: boolean) {
  const callback = useRef(onNear);
  useEffect(() => {
    callback.current = onNear;
  });
  useEffect(() => {
    const element = target.current;
    if (!active || !element || typeof IntersectionObserver === 'undefined') return;
    const observer = new IntersectionObserver((entries) => {
      if (entries.some((entry) => entry.isIntersecting)) callback.current();
    }, { rootMargin: '400px 0px' });
    observer.observe(element);
    return () => observer.disconnect();
  }, [target, active]);
}

// Every restaurant serving the address, nearest first. Wave M2: 20 at a time (GET /stores?page=&per_page=), the next
// page as the list is scrolled; a search loads the remaining pages, so it still looks at every store.
export default function Stores() {
  const { t } = useLanguageStore();
  const text = catalogTexts.use();
  const [searchQuery, setSearchQuery] = useState('');
  // Favourite restaurants of this visit (not stored anywhere yet)
  const [favoriteStores, setFavoriteStores] = useState<string[]>([]);
  const { addresses, selectedAddressId } = useAddressStore();
  const activeAddress = addresses.find(a => a.id === selectedAddressId) || addresses[0];
  const location = useMemo(() => getLocationParams(activeAddress), [activeAddress]);
  const searching = searchQuery.trim() !== '';

  const pages = useStorePages(location, STORES_PER_PAGE, searching);
  const { stores, total, hasNextPage, isFetchingNextPage, isFetchNextPageError, fetchNextPage } = pages;
  const loading = pages.isPending;
  // A later page that failed keeps the pages already there (its own retry is under the list)
  const error = pages.isError && !pages.data ? pages.error : null;

  const sentinel = useRef<HTMLDivElement | null>(null);
  useNearScreen(sentinel, () => {
    if (hasNextPage && !isFetchingNextPage && !isFetchNextPageError) void fetchNextPage();
  }, !loading && !error && hasNextPage === true);

  const toggleFavoriteStore = (uuid: string) => {
    hapticFeedback('medium');
    setFavoriteStores(prev =>
      prev.includes(uuid) ? prev.filter(id => id !== uuid) : [...prev, uuid]
    );
  };

  const filteredStores = useMemo(() => searchStores(stores, searchQuery, true), [stores, searchQuery]);
  // The count of the header: every store serving the address (the server says how many), or the matches of a search
  const count = searching ? filteredStores.length : (total ?? filteredStores.length);
  // Analytics (wave P): how many stores a search found and how long it was, never what was typed. Once every page is in
  useTrackSearch(searchQuery, filteredStores.length, !loading && (!hasNextPage || isFetchNextPageError));

  return (
    <div className="flex flex-col px-5 pb-6 animate-fade-in">
      <PageHeader
        back
        title={text('allStores')}
        subtitle={loading ? <HeaderLine /> : error ? NBSP : text('storeCount', { count })}
      />

      <SearchField value={searchQuery} onChange={setSearchQuery} placeholder={text('storeSearch')} className="mt-2" />

      <Link
        to="/stores/ranking"
        onClick={() => hapticFeedback('light')}
        className="mt-1 mb-1 flex min-h-11 items-center gap-2 self-start text-note font-bold text-fg focus-visible:outline-2 focus-visible:outline-brand"
      >
        <Info aria-hidden="true" className="size-[18px] shrink-0" />
        {t('rankingLink')}
      </Link>

      {error ? (
        <InlineError onRetry={() => void pages.refetch()} />
      ) : loading ? (
        <div className="flex flex-col" aria-busy="true">
          {[1, 2, 3, 4].map((i) => (
            <div key={i} className="flex items-center gap-3.5 py-3">
              <div className="h-23 w-26 animate-pulse rounded-tile bg-soft" />
              <div className="flex-1 space-y-2">
                <div className="h-4 w-2/3 animate-pulse rounded-control bg-soft" />
                <div className="h-3 w-full animate-pulse rounded-control bg-soft" />
              </div>
            </div>
          ))}
        </div>
      ) : filteredStores.length === 0 && !hasNextPage ? (
        !searching && Object.keys(location).length > 0 ? <OutOfAreaState /> :
        <EmptyState icon={Store} title={text('storesNotFound')} />
      ) : (
        <div className="flex flex-col animate-fade-in">
          {filteredStores.map((store) => (
            <StoreCard
              key={store.id}
              store={store}
              variant="row"
              isFavorite={favoriteStores.includes(store.uuid)}
              onToggleFavorite={() => toggleFavoriteStore(store.uuid)}
            />
          ))}
          {hasNextPage && (
            <div ref={sentinel} className="flex flex-col items-center gap-2 py-3">
              {isFetchNextPageError ? (
                <InlineError onRetry={() => void fetchNextPage()} />
              ) : (
                <ShopButton kind="soft" size="sm" onClick={() => void fetchNextPage()} disabled={isFetchingNextPage} aria-busy={isFetchingNextPage || undefined}>
                  {text(isFetchingNextPage ? 'loadingMore' : 'showMore')}
                </ShopButton>
              )}
            </div>
          )}
        </div>
      )}
    </div>
  );
}
