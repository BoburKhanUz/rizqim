import { useState, useMemo } from 'react';
import { useCartStore } from '../store/cartStore';
import { useAddressStore } from '../store/useAddressStore';
import { hapticFeedback } from '../lib/telegram';
import { BrandLogo, EmptyState, InlineError, PageHeader, ProductImage, cx } from '../components/ui';
import { BAND, RoundButton, ShopButton, ShopSection, shopButtonClasses } from '../components/look';
import { ArrowLeft, ChevronDown, Search } from 'lucide-react';
import HeroPromoSlider from '../components/HeroPromoSlider';
import { Link, useNavigate } from 'react-router-dom';
import ProductSheet from '../components/ProductSheet';
import { NotificationBell } from '../components/catalog/NotificationBell';
import { AddButton } from '../components/catalog/AddButton';
import { CategoryTile } from '../components/catalog/CategoryTile';
import { DishRow } from '../components/catalog/DishRow';
import { DISH_GRID, ProductCard, ProductCardSkeletons } from '../components/catalog/ProductCard';
import { SoldOutBadge } from '../components/catalog/SoldOutBadge';
import { Offscreen } from '../components/catalog/Offscreen';
import { ReplaceCartDialog } from '../components/catalog/ReplaceCartDialog';
import { SearchField } from '../components/catalog/SearchField';
import { StoreCard } from '../components/catalog/StoreCard';
import { catalogTexts } from '../i18n/extra/catalog';
import OutOfAreaState from '../features/address/OutOfAreaState';
import { PICTURES } from '../pictures';
import { useBackLayer } from '../platform/hooks';
import { useLanguageStore } from '../store/languageStore';
import { formatMoney } from '../lib/format';
import { formatQuantity, isMeasuredUnit, unitLabel } from '../lib/quantity';
import { isProductSoldOut } from '../lib/stock';
import { getProductBasePrice } from '../lib/catalog';
import { getLocationParams } from '../lib/location';
import { cardToProduct, HOME_STORES_PER_PAGE, isAcceptingOrders, searchCards, searchStores } from '../lib/marketplace';
import { useCardToCart, useFeedCards, useStorePages } from '../hooks/useMarketplace';
import { useTrackSearch } from '../hooks/useAnalytics';
import type { Category, ProductCardItem } from '../types';

const NO_CATEGORIES: Category[] = [];
const NO_CARDS: ProductCardItem[] = [];
// The nearest restaurants on the home screen; the rest are one tap away
const HOME_STORES_SHOWN = 5;

// The home screen; while something is being searched, only the field and what was found (one page: the field keeps the
// focus). Wave M2: the dishes are light cards (GET /catalog?view=cards: the "+" of a dish without options adds
// it at once, the others load their store's menu for the product sheet) and the stores come a page at a time (the
// first few are shown). The search looks at the feed's cards (dish, description, restaurant) and at every
// store serving the address: while it is in use the remaining store pages are loaded.
export default function Home() {
  const navigate = useNavigate();
  const t = catalogTexts.use();
  const back = useLanguageStore((state) => state.t('back'));
  const { addresses, selectedAddressId } = useAddressStore();
  const activeAddress = addresses.find(a => a.id === selectedAddressId) || addresses[0];
  const location = useMemo(() => getLocationParams(activeAddress), [activeAddress]);

  const cartItems = useCartStore((state) => state.items);

  const [searchQuery, setSearchQuery] = useState('');
  const query = searchQuery.trim().toLowerCase();
  const searching = query !== '';
  const stopSearching = () => setSearchQuery('');
  useBackLayer(searching, stopSearching);

  const feed = useFeedCards(location);
  const storePages = useStorePages(location, HOME_STORES_PER_PAGE, searching);
  const stores = storePages.stores;

  // Each card's store says whether it takes orders now (`store.accepting_orders`, the store list's rule)
  const accepting = (card: ProductCardItem) => isAcceptingOrders(card.store);
  const cart = useCardToCart();

  // Favourite restaurants of this visit (not stored anywhere yet)
  const [favoriteStores, setFavoriteStores] = useState<string[]>([]);

  const toggleFavoriteStore = (uuid: string) => {
    hapticFeedback('light');
    setFavoriteStores(prev =>
      prev.includes(uuid) ? prev.filter(id => id !== uuid) : [...prev, uuid]
    );
  };

  const categories = feed.data?.categories ?? NO_CATEGORIES;
  const cards = feed.data?.products ?? NO_CARDS;
  const promos = feed.data?.promos ?? [];
  const parentCategories = useMemo(() => categories.filter(c => !c.parent_id), [categories]);
  const searchedProducts = useMemo(() => searchCards(cards, searchQuery), [cards, searchQuery]);
  const shownStores = searching ? searchStores(stores, query) : stores.slice(0, HOME_STORES_SHOWN);
  // Analytics (wave P): the count of dishes and stores a search found and its length, never what was typed
  useTrackSearch(searchQuery, searchedProducts.length + shownStores.length, !feed.isPending && !storePages.isPending && (!storePages.hasNextPage || storePages.isFetchNextPageError));
  // Wave P: a marketplace without any store yet (a fresh production; the customer signed in with `store: null`)
  const marketplaceEmpty = !searching && stores.length === 0 && cards.length === 0;
  // Both lists are narrowed to the selected address: with one set, an empty answer means no store serves it
  const nothingAtAddress = marketplaceEmpty && Object.keys(location).length > 0;

  // A later store page that failed (a search loading the rest) keeps what is there
  const error = feed.error ?? (storePages.data ? null : storePages.error);
  const loading = feed.isPending || storePages.isPending;

  if (error) {
    return (
      <div className="flex flex-col gap-4 px-5 pb-4">
        <PageHeader title={<BrandLogo />} />
        <InlineError
          onRetry={() => {
            if (feed.error) void feed.refetch();
            if (storePages.error) void storePages.refetch();
          }}
        />
      </div>
    );
  }
  if (loading) {
    return (
      <div className="flex flex-col gap-4.5 px-5 pb-6 pt-3.5" aria-busy="true">
        <div className="-mb-1 flex items-center gap-3">
          <div className="h-8.5 w-9.5 animate-pulse rounded-control bg-soft" />
          <div className="flex-1 space-y-2">
            <div className="h-3 w-24 animate-pulse rounded-control bg-soft" />
            <div className="h-4 w-40 animate-pulse rounded-control bg-soft" />
          </div>
          <div className="size-11 animate-pulse rounded-full bg-soft" />
        </div>
        <div className="h-[50px] animate-pulse rounded-field bg-soft" />
        <div className="flex gap-3 overflow-hidden">
          {[1, 2, 3, 4, 5].map((i) => (
            <div key={i} className="flex shrink-0 flex-col items-center gap-1.5">
              <div className="size-[62px] animate-pulse rounded-tile bg-soft" />
              <div className="h-4 w-12 animate-pulse rounded-control bg-soft" />
            </div>
          ))}
        </div>
        <div className="h-29 animate-pulse rounded-photo bg-soft" />
        {[1, 2].map((i) => (
          <div key={i} className="space-y-2.5">
            <div className="h-37 animate-pulse rounded-photo bg-soft" />
            <div className="h-5 w-1/2 animate-pulse rounded-control bg-soft" />
          </div>
        ))}
        <div className={DISH_GRID}>
          <ProductCardSkeletons />
        </div>
      </div>
    );
  }

  // The highlighted dish of the day (from the API)
  const featuredProduct = feed.data?.highlight_product ?? null;
  const cartQtyOf = (card: ProductCardItem) => cartItems.filter((item) => item.productId === card.id).reduce((sum, item) => sum + item.quantity, 0);
  const openStoreOf = (card: ProductCardItem) => (card.store?.uuid ? () => navigate(`/store/${card.store.uuid}`) : undefined);

  return (
    <div className="flex flex-col gap-4.5 px-5 pb-6 pt-3.5 animate-fade-in">
      {searching ? (
        <h1 className="sr-only">{t('homeSearch')}</h1>
      ) : (
        <header className="-mb-1 flex items-center gap-3">
          <h1 className="flex shrink-0">
            <BrandLogo mark />
          </h1>
          <button
            type="button"
            onClick={() => navigate('/profile')}
            className="min-h-11 min-w-0 flex-1 cursor-pointer rounded-control text-left focus-visible:outline-2 focus-visible:outline-brand"
          >
            <span className="block text-footnote text-fg-muted">{t('deliveryTo')}</span>
            <span className="flex items-center gap-1 text-item font-bold text-fg">
              <span className="truncate">{activeAddress ? activeAddress.address : t('addAddress')}</span>
              <ChevronDown aria-hidden="true" className="size-[18px] shrink-0" />
            </span>
          </button>
          <NotificationBell />
        </header>
      )}

      {!marketplaceEmpty && (
        <div className="flex items-center gap-1.5">
          {searching && <RoundButton icon={ArrowLeft} label={back} onClick={stopSearching} className="-ml-3" />}
          <SearchField value={searchQuery} onChange={setSearchQuery} placeholder={t('homeSearch')} className="min-w-0 flex-1" />
        </div>
      )}

      {!searching && parentCategories.length > 0 && (
        <section aria-label={t('categories')} className="scrollbar-hide -mx-5 flex overflow-x-auto px-4">
          {parentCategories.map((cat) => (
            <Link
              key={cat.id}
              to={`/category/${cat.id}`}
              onClick={() => hapticFeedback('light')}
              className="flex w-[74px] shrink-0 flex-col items-center gap-1.5 rounded-tile transition-transform focus-visible:outline-2 focus-visible:outline-offset-[-2px] focus-visible:outline-brand motion-safe:active:scale-95"
            >
              <CategoryTile category={cat} />
              <span className="line-clamp-2 w-full px-0.5 text-center text-footnote font-semibold break-words hyphens-auto text-fg">{cat.name}</span>
            </Link>
          ))}
        </section>
      )}

      {!searching && <HeroPromoSlider promos={promos} />}

      {/* What a search found: the dishes, then the restaurants */}
      {searching && (
        <ShopSection
          title={t('dishes')}
          action={<span className="text-note text-fg-muted">{t('resultCount', { count: searchedProducts.length })}</span>}
          className="gap-1!"
        >
          {searchedProducts.length === 0 ? (
            <EmptyState icon={Search} title={t('nothingFound')} text={t('tryOtherWord')} />
          ) : (
            <div className="divide-y divide-line">
              {searchedProducts.map((card) => {
                const product = cardToProduct(card);
                const soldOut = isProductSoldOut(product);
                const quantity = cartQtyOf(card);
                return (
                  <Offscreen key={card.id} as="article" name={`found:${card.id}`} estimate={140}>
                    <DishRow
                      name={card.name}
                      note={[card.store?.name, card.description].filter(Boolean).join('. ')}
                      price={
                        <>
                          {formatMoney(getProductBasePrice(product))}
                          {isMeasuredUnit(card.unit ?? undefined) && <span className="text-note font-medium text-fg-muted"> / {unitLabel(card.unit ?? undefined)}</span>}
                        </>
                      }
                      image={card.image_url}
                      thumbs={card.image_thumb_urls}
                      off={soldOut || !accepting(card)}
                      state={soldOut ? <SoldOutBadge className="self-start" /> : accepting(card) ? undefined : <p className="text-note text-fg-muted">{t('notAccepting')}</p>}
                      onOpen={openStoreOf(card)}
                      control={!soldOut && accepting(card) && (
                        <AddButton
                          label={quantity > 0 ? `${t('addNamed', { name: card.name })}. ${t('inCart', { quantity })}` : t('addNamed', { name: card.name })}
                          count={quantity > 0 ? (isMeasuredUnit(card.unit ?? undefined) ? formatQuantity(quantity, card.unit) : String(quantity)) : undefined}
                          busy={cart.loadingId === card.id}
                          onClick={() => void cart.start(card)}
                          className="bottom-1.5 right-1.5"
                        />
                      )}
                    />
                  </Offscreen>
                );
              })}
            </div>
          )}
        </ShopSection>
      )}

      {/* Restaurants */}
      {shownStores.length > 0 && (
        <ShopSection
          title={t('restaurants')}
          className={cx('pt-1', searching && cx(BAND, 'gap-1! pt-4!'))}
          action={
            !searching && (
              <Link to="/stores" onClick={() => hapticFeedback('light')} className={shopButtonClasses({ kind: 'link', className: '-my-2 text-body!' })}>
                {t('showAll')}
              </Link>
            )
          }
        >
          {shownStores.map((store) => (
            <StoreCard
              key={store.id}
              store={store}
              variant={searching ? 'row' : 'cover'}
              isFavorite={favoriteStores.includes(store.uuid)}
              onToggleFavorite={() => toggleFavoriteStore(store.uuid)}
            />
          ))}
        </ShopSection>
      )}

      {nothingAtAddress && <OutOfAreaState />}

      {marketplaceEmpty && !nothingAtAddress && (
        <div className="flex flex-col items-center px-3 pt-24 text-center">
          <img src={PICTURES.noStores} alt="" decoding="async" className="h-40 w-auto" />
          <h2 className="mt-7 text-screen font-extrabold text-fg">{t('noStoresTitle')}</h2>
          <p className="mt-2 text-item leading-normal text-fg-muted">{t('noStoresText')}</p>
        </div>
      )}

      {/* The dish of the day */}
      {featuredProduct && !searching && (
        <section aria-label={t('dishOfDay')} className="flex items-center gap-4 rounded-photo bg-soft p-4">
          <div className="flex min-w-0 flex-1 flex-col items-start gap-1">
            <p className="text-footnote font-semibold text-fg-muted">{t('dishOfDay')}</p>
            <h2 className="line-clamp-2 text-headline font-bold text-fg">{featuredProduct.name}</h2>
            {featuredProduct.description && <p className="line-clamp-1 text-note text-fg-muted">{featuredProduct.description}</p>}
            <p className="text-item font-bold text-fg">{formatMoney(getProductBasePrice(cardToProduct(featuredProduct)))}</p>
            {accepting(featuredProduct) ? (
              <ShopButton size="sm" className="mt-1.5" onClick={() => void cart.start(featuredProduct)} disabled={cart.loadingId === featuredProduct.id}>
                {t('orderDish')}
              </ShopButton>
            ) : (
              <p className="text-note font-semibold text-fg-muted">{t('notAccepting')}</p>
            )}
          </div>
          <ProductImage src={featuredProduct.image_url} thumbs={featuredProduct.image_thumb_urls} sizes="96px" className="size-24 rounded-tile" />
        </section>
      )}

      {/* Dishes of all restaurants */}
      {!marketplaceEmpty && !searching && (
        <ShopSection title={t('recommended')} className="pt-1">
          <div className={DISH_GRID}>
            {cards.map((card) => (
              <ProductCard
                key={card.id}
                product={cardToProduct(card)}
                storeName={card.store?.name}
                priceUnit={card.unit}
                cartQty={cartQtyOf(card)}
                onOpen={openStoreOf(card)}
                onAdd={() => void cart.start(card)}
                busy={cart.loadingId === card.id}
                blockedText={accepting(card) ? undefined : t('notAccepting')}
              />
            ))}
          </div>
        </ShopSection>
      )}

      <ReplaceCartDialog pending={cart.pending} onClose={cart.clearPending} />

      {/* The page of a dish with options: variant, modifiers, weight (from its store's menu) */}
      <ProductSheet
        isOpen={!!cart.sheetProduct}
        onClose={cart.closeSheet}
        product={cart.sheetProduct}
        availability={cart.availability}
        storeName={feed.data?.products.find((card) => card.id === cart.sheetProduct?.id)?.store?.name}
        onAdd={cart.addFromSheet}
      />
    </div>
  );
}
