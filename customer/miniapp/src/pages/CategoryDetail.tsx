import { useQuery, useQueryClient } from '@tanstack/react-query';
import { useState, useMemo } from 'react';
import { useParams, useNavigate } from 'react-router-dom';
import { useCartStore } from '../store/cartStore';
import { catalogTexts } from '../i18n/extra/catalog';
import { useCardToCart, useFeedCards, feedKey, fetchStoresPage } from '../hooks/useMarketplace';
import { useTrackSearch } from '../hooks/useAnalytics';
import { useAddressStore } from '../store/useAddressStore';
import { NBSP } from '../lib/format';
import { getLocationParams } from '../lib/location';
import { storeText } from '../lib/storeText';
import OutOfAreaState from '../features/address/OutOfAreaState';
import { cardToProduct, isAcceptingOrders, searchCards } from '../lib/marketplace';
import { Search, ShoppingBag, X } from 'lucide-react';
import ProductSheet from '../components/ProductSheet';
import { EmptyState, InlineError, PageHeader, cx } from '../components/ui';
import { Chip, RoundButton } from '../components/look';
import { useBackLayer } from '../platform/hooks';
import { useLanguageStore } from '../store/languageStore';
import { CHIP_ROW } from '../components/catalog/chips';
import { HeaderLine } from '../components/catalog/HeaderLine';
import { DISH_GRID, ProductCard, ProductCardSkeletons } from '../components/catalog/ProductCard';
import { ReplaceCartDialog } from '../components/catalog/ReplaceCartDialog';
import { SearchField } from '../components/catalog/SearchField';
import type { Category, FeedCards, ProductCardItem } from '../types';

const NO_CATEGORIES: Category[] = [];
const NO_CARDS: ProductCardItem[] = [];

export default function CategoryDetail() {
  const { id } = useParams();
  const navigate = useNavigate();
  const t = catalogTexts.use();
  const close = useLanguageStore((state) => state.t('close'));
  const cartItems = useCartStore((state) => state.items);
  const { addresses, selectedAddressId } = useAddressStore();
  const activeAddress = addresses.find(a => a.id === selectedAddressId) || addresses[0];
  // Wave M2: the category's dishes of the stores serving the address (as the home feed), as light cards
  const location = useMemo(() => getLocationParams(activeAddress), [activeAddress]);
  const feed = useFeedCards(location, id, Boolean(id));
  const cart = useCardToCart();
  // Until this category's dishes are in, the categories are the home feed's (when the customer comes from there): the
  // name and the chips are there from the first frame and nothing below them moves
  const queryClient = useQueryClient();
  const categories = feed.data?.categories ?? queryClient.getQueryData<FeedCards>(feedKey(location))?.categories ?? NO_CATEGORIES;
  const products = feed.data?.products ?? NO_CARDS;
  const loading = feed.isPending;
  const error = feed.error;
  // An empty category may be an address no store delivers to at all: asked only then
  const serving = useQuery({
    queryKey: ['market', 'stores', location, 'any'] as const,
    queryFn: () => fetchStoresPage(location, 1, 1),
    enabled: !loading && !error && products.length === 0 && Object.keys(location).length > 0,
    staleTime: 60_000,
  });
  const outOfArea = products.length === 0 && serving.data?.stores.length === 0;

  const [selectedSubCategoryId, setSelectedSubCategoryId] = useState<number | null>(null);
  const [searchQuery, setSearchQuery] = useState('');
  const [searchOpen, setSearchOpen] = useState(false);

  const currentCategory = useMemo(() => {
    return categories.find(c => c.id === Number(id));
  }, [categories, id]);

  const subCategories = useMemo(() => {
    return categories.filter(c => c.parent_id === Number(id));
  }, [categories, id]);

  const filteredProducts = useMemo(() => {
    const result = selectedSubCategoryId ? products.filter(p => p.category_id === selectedSubCategoryId) : products;
    return searchCards(result, searchQuery);
  }, [products, selectedSubCategoryId, searchQuery]);

  // Analytics (wave P): how many dishes a search found and how long it was, never what was typed
  useTrackSearch(searchQuery, filteredProducts.length, !loading);

  const closeSearch = () => {
    setSearchOpen(false);
    setSearchQuery('');
  };
  useBackLayer(searchOpen, closeSearch);

  return (
    <div className="flex flex-col gap-4 px-5 pb-6 animate-fade-in">
      <PageHeader
        back
        title={storeText(currentCategory?.name, 'category')}
        subtitle={loading ? <HeaderLine /> : error ? NBSP : t('dishCount', { count: filteredProducts.length })}
        action={
          <RoundButton
            icon={searchOpen ? X : Search}
            tone="soft"
            label={searchOpen ? close : t('dishSearch')}
            aria-expanded={searchOpen}
            onClick={() => (searchOpen ? closeSearch() : setSearchOpen(true))}
          />
        }
      />

      {searchOpen && <SearchField autoFocus value={searchQuery} onChange={setSearchQuery} placeholder={t('dishSearch')} />}

      {subCategories.length > 0 && (
        <div className={CHIP_ROW}>
          {[{ id: null, name: t('all') }, ...subCategories].map((subCat) => {
            const isSelected = selectedSubCategoryId === subCat.id;
            return (
              <Chip key={subCat.id ?? 'all'} selected={isSelected} onClick={() => setSelectedSubCategoryId(subCat.id === null || isSelected ? null : subCat.id)}>
                {subCat.name}
              </Chip>
            );
          })}
        </div>
      )}

      {error ? (
        <InlineError onRetry={() => void feed.refetch()} />
      ) : loading ? (
        <div className={DISH_GRID} aria-busy="true">
          <ProductCardSkeletons />
        </div>
      ) : outOfArea ? (
        <OutOfAreaState />
      ) : filteredProducts.length === 0 ? (
        <EmptyState
          icon={ShoppingBag}
          title={t('dishesNotFound')}
          text={t(searchQuery.trim() ? 'tryOtherWord' : 'categoryEmpty')}
        />
      ) : (
        <div className={cx(DISH_GRID, 'animate-fade-in')}>
          {filteredProducts.map((card) => {
            const matchStore = card.store;
            const cartQty = cartItems
              .filter(item => item.productId === card.id)
              .reduce((sum, item) => sum + item.quantity, 0);

            return (
              <ProductCard
                key={card.id}
                product={cardToProduct(card)}
                storeName={matchStore?.name}
                priceUnit={card.unit}
                cartQty={cartQty}
                onOpen={matchStore ? () => navigate(`/store/${matchStore.uuid}`) : undefined}
                onAdd={() => void cart.start(card)}
                busy={cart.loadingId === card.id}
                blockedText={isAcceptingOrders(matchStore) ? undefined : t('notAccepting')}
              />
            );
          })}
        </div>
      )}

      {/* The page of a dish: variant, modifiers, weight */}
      {cart.sheetProduct && (
        <ProductSheet
          isOpen
          product={cart.sheetProduct}
          availability={cart.availability}
          storeName={products.find((card) => card.id === cart.sheetProduct?.id)?.store?.name}
          onClose={cart.closeSheet}
          onAdd={cart.addFromSheet}
        />
      )}

      <ReplaceCartDialog pending={cart.pending} onClose={cart.clearPending} />
    </div>
  );
}
