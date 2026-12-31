import { useState, useEffect, useMemo } from 'react';
import { useQuery } from '@tanstack/react-query';
import { Link, useParams, useNavigate, useSearchParams } from 'react-router-dom';
import { useCartStore } from '../store/cartStore';
import { hapticFeedback } from '../lib/telegram';
import { isTelegramHost, selectionChanged } from '../lib/twa';
import { EmptyState, InlineError, cx } from '../components/ui';
import { ActionBar, Chip, NightNotice, RoundButton, SoftNotice, shopButtonClasses } from '../components/look';
import { useBackLayer } from '../platform/hooks';
import { realImageUrl } from '../lib/image';
import api from '../services/api';
import { ArrowLeft, ChevronDown, Clock, RotateCcw, Search, Store as StoreIcon } from 'lucide-react';
import ProductSheet from '../components/ProductSheet';
import { AddButton } from '../components/catalog/AddButton';
import { CHIP_ROW } from '../components/catalog/chips';
import { DishRow, DishRowSkeleton } from '../components/catalog/DishRow';
import { FavoriteButton } from '../components/catalog/FavoriteButton';
import { Offscreen } from '../components/catalog/Offscreen';
import { QuantityStepper } from '../components/catalog/QuantityStepper';
import { Rating } from '../components/catalog/Rating';
import { ReplaceCartDialog } from '../components/catalog/ReplaceCartDialog';
import { SearchField } from '../components/catalog/SearchField';
import { SoldOutBadge } from '../components/catalog/SoldOutBadge';
import { StoreLogo } from '../components/catalog/StoreLogo';
import { StoreReviews } from '../components/catalog/StoreReviews';
import { useAddToCart } from '../hooks/useAddToCart';
import { useMenuAvailability } from '../hooks/useMenuAvailability';
import { useTrackOnce, useTrackSearch } from '../hooks/useAnalytics';
import { track } from '../lib/analytics';
import { getVariantStock } from '../lib/stock';
import { availabilityView, isProductUnavailable } from '../lib/menuAvailability';
import { formatQuantity, isMeasuredUnit, unitLabel } from '../lib/quantity';
import { formatMoney } from '../lib/format';
import { getProductBasePrice, getStoreInfo, hasSeveralPrices, needsProductSheet } from '../lib/catalog';
import { isAcceptingOrders } from '../lib/marketplace';
import { ownText, storeText } from '../lib/storeText';
import { hasSellerDetails } from '../lib/receipts';
import { ReturnPolicyInfo, SellerInfo } from '../components/SellerInfo';
import { useLanguageStore } from '../store/languageStore';
import { catalogTexts } from '../i18n/extra/catalog';
import type { ApiResponse, BranchAvailability, Category, Product, StoreCatalog, StoreCatalogStore } from '../types';

// The photo: on the usual phone 228px, 28 of them under the sheet
const COVER = 'h-[min(228px,32svh)]';
const TAB = 'min-h-11 shrink-0 cursor-pointer whitespace-nowrap border-b-3 border-t-3 border-t-transparent text-body focus-visible:outline-2 focus-visible:outline-offset-[-2px] focus-visible:outline-brand';
const SUMMARY =
  'flex min-h-13 cursor-pointer list-none items-center gap-3 text-body font-bold text-fg focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand [&::-webkit-details-marker]:hidden';

// The page of a restaurant: its menu, and over it a dish. Its reviews are the same page with ?section=reviews, a search in
// the menu takes the place of the photo and the facts.
export default function StoreDetail() {
  const { id: uuid } = useParams();
  const navigate = useNavigate();
  const [searchParams] = useSearchParams();
  const showReviews = searchParams.get('section') === 'reviews';
  const { items: cartItems, removeItem, updateQuantity } = useCartStore();
  // The dish whose "- 1 +" is open on its photo: the last one added; the others show only how many there are
  const [countingId, setCountingId] = useState<number | null>(null);
  const { t } = useLanguageStore();
  const text = catalogTexts.use();

  const [store, setStore] = useState<StoreCatalogStore | null>(null);
  const [catalogAvailability, setCatalogAvailability] = useState<BranchAvailability[] | undefined>(undefined);
  const [categories, setCategories] = useState<Category[]>([]);
  const [products, setProducts] = useState<Product[]>([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<unknown>(null);
  const [reloadKey, setReloadKey] = useState(0); // bumped by "Qayta urinish" after a failed load

  const [selectedParentCategoryId, setSelectedParentCategoryId] = useState<number | null>(null);
  const [selectedSubCategoryId, setSelectedSubCategoryId] = useState<number | null>(null);
  const [menuSearch, setMenuSearch] = useState<string | null>(null); // null: not searching
  const query = (menuSearch ?? '').trim().toLowerCase();
  const closeSearch = () => setMenuSearch(null);
  useBackLayer(menuSearch !== null, closeSearch);
  const [isFav, setIsFav] = useState(false); // Favourite of this visit (not stored anywhere yet)

  useEffect(() => {
    if (!uuid) return;
    let cancelled = false;
    const fetchStoreCatalog = async () => {
      try {
        setError(null);
        const res = await api.get<ApiResponse<StoreCatalog>>(`/catalog?store_id=${uuid}`);
        if (res.data.success && !cancelled) {
          setStore(res.data.data.store);
          setCategories(res.data.data.categories);
          setProducts(res.data.data.products);
          setCatalogAvailability(res.data.data.availability);
        }
      } catch (err) {
        if (!cancelled) setError(err);
      } finally {
        if (!cancelled) setLoading(false);
      }
    };
    fetchStoreCatalog();
    return () => {
      cancelled = true;
    };
  }, [uuid, reloadKey]);

  // Reads the menu again behind the one on the screen when the queries of ['market'] are asked for anew: the installed
  // app does so after a while in the background (features/appshell/ShellRouting.tsx). By itself it asks for nothing,
  // and a read that fails leaves the menu as it is
  useQuery({
    queryKey: ['market', 'store-page', uuid] as const,
    queryFn: async ({ signal }) => {
      const { data } = await api.get<ApiResponse<StoreCatalog>>(`/catalog?store_id=${uuid}`, { signal });
      if (data.success && !signal.aborted) {
        setError(null);
        setStore(data.data.store);
        setCategories(data.data.categories);
        setProducts(data.data.products);
        setCatalogAvailability(data.data.availability);
      }
      return true;
    },
    initialData: true,
    enabled: Boolean(uuid),
    staleTime: Infinity,
    gcTime: 0,
    retry: false,
  });

  // A promo banner links here with ?product_id=...: that product's selector opens once the menu has loaded,
  // until the customer closes it.
  const targetProductId = searchParams.get('product_id');
  const [dismissedTargetId, setDismissedTargetId] = useState<string | null>(null);
  const targetProduct = useMemo(() => {
    if (!targetProductId || targetProductId === dismissedTargetId) return null;
    return products.find(p => p.id.toString() === targetProductId) ?? null;
  }, [targetProductId, dismissedTargetId, products]);

  // What the store cannot offer right now: the first picture from GET /catalog/availability (the catalog's own copy
  // until it arrives), then kept current by events / polling
  const { branches: availabilityBranches } = useMenuAvailability(store?.id, catalogAvailability);
  const availability = useMemo(() => availabilityView(availabilityBranches), [availabilityBranches]);
  const cart = useAddToCart({ storeInfoOf: () => getStoreInfo(store), availability });
  // Wave M2: open now, not order-locked and reachable (`accepting_orders`); a store that is not shows its menu only
  const canOrder = store !== null && store.is_open && isAcceptingOrders(store);
  const variantModalProduct = cart.sheetProduct ?? (canOrder ? targetProduct : null);

  // Analytics (wave P): the store's page was seen, once per store (not per refetch or re-render)
  useTrackOnce(store ? String(store.id) : null, () => {
    if (store) track('store_view', { store_id: store.id });
  });
  const trackCategory = (categoryId: number) => {
    if (store) track('category_view', { store_id: store.id, category_id: categoryId });
  };

  const parentCategories = useMemo(() => {
    return categories.filter(c => !c.parent_id);
  }, [categories]);

  const subCategories = useMemo(() => {
    if (!selectedParentCategoryId) return [];
    return categories.filter(c => c.parent_id === selectedParentCategoryId);
  }, [categories, selectedParentCategoryId]);

  const filteredProducts = useMemo(() => {
    let filtered = products;
    if (query) {
      filtered = filtered.filter((p) => p.name.toLowerCase().includes(query) || (p.description ?? '').toLowerCase().includes(query));
    } else if (selectedSubCategoryId) {
      filtered = filtered.filter(p => p.category_id === selectedSubCategoryId);
    } else if (selectedParentCategoryId) {
      const subIds = categories.filter(c => c.parent_id === selectedParentCategoryId).map(c => c.id);
      filtered = filtered.filter(p => p.category_id === selectedParentCategoryId || subIds.includes(p.category_id));
    }
    return filtered;
  }, [products, categories, selectedParentCategoryId, selectedSubCategoryId, query]);
  // Analytics (wave P): how many dishes a search found and how long it was, never what was typed
  useTrackSearch(menuSearch ?? '', filteredProducts.length, !loading, store?.id);

  const groupedProducts = useMemo(() => {
    const groups: Record<string, Product[]> = {};
    filteredProducts.forEach(product => {
      const category = categories.find(c => c.id === product.category_id);
      const catName = ownText(category?.name) ?? ''; // '': the dishes without a category
      if (!groups[catName]) {
        groups[catName] = [];
      }
      groups[catName].push(product);
    });
    return groups;
  }, [filteredProducts, categories]);

  const toggleFavoriteStore = () => {
    hapticFeedback('light');
    setIsFav(!isFav);
  };

  // "-" takes one unit off the product's first cart line (the line goes when it was the last unit)
  const handleDecrement = (line: { id: string; quantity: number }) => {
    hapticFeedback('light');
    if (line.quantity > 1) updateQuantity(line.id, line.quantity - 1);
    else removeItem(line.id);
  };

  const back = () => ((window.history.state?.idx ?? 0) > 0 ? navigate(-1) : navigate('/', { replace: true }));

  if (error) {
    return (
      <div className="p-5">
        <InlineError
          onRetry={() => {
            setLoading(true);
            setReloadKey((key) => key + 1);
          }}
        />
      </div>
    );
  }
  if (loading || !store) {
    return (
      <div aria-busy="true">
        <div className={cx('animate-pulse bg-soft', COVER)} />
        <div className="relative -mt-7 flex flex-col gap-4 rounded-t-panel bg-page px-5 pt-5">
          <div className="h-7 w-1/2 animate-pulse rounded-control bg-soft" />
          <div className="h-4 w-3/4 animate-pulse rounded-control bg-soft" />
          <div>
            <DishRowSkeleton />
            <DishRowSkeleton />
            <DishRowSkeleton />
          </div>
        </div>
      </div>
    );
  }
  if (showReviews) return <StoreReviews store={store} />;

  const rating = Number(store.rating);
  const hasRating = rating > 0 && store.review_count > 0;
  const minOrder = store.min_order > 0 ? store.min_order : null;
  // Priced by the kilometre the store's flat fee is not what anybody pays: the least a delivery costs stands for it
  const feeFrom = store.delivery_fee_from;
  const fee = feeFrom === undefined ? store.delivery_fee : Number(feeFrom);
  const deliveryFee = fee > 0 ? fee : null;
  const reviewCount = store.ratings?.length ?? 0;
  const photo = realImageUrl(store.banner_url);
  const facts = [
    { label: text('factTime'), value: store.delivery_time },
    { label: text('factDelivery'), value: deliveryFee === null ? null : feeFrom === undefined ? formatMoney(deliveryFee) : text('priceFrom', { amount: formatMoney(deliveryFee) }) },
    { label: text('factMinOrder'), value: minOrder === null ? null : formatMoney(minOrder) },
  ].filter((fact) => Boolean(fact.value));
  const returnPolicy = store.seller?.return_policy?.trim();
  const reviewsParams = new URLSearchParams(searchParams);
  reviewsParams.set('section', 'reviews');
  const groups = Object.entries(groupedProducts);
  // Pinned to the bottom, unless the cart bar is there already
  const hasCart = cartItems.length > 0;
  const otherStores = (
    <Link to="/stores" onClick={() => hapticFeedback('light')} className={shopButtonClasses({ kind: 'soft', fullWidth: true })}>
      {text('otherStores')}
    </Link>
  );

  const dishControl = (product: Product) => {
    const lines = cartItems.filter((item) => item.productId === product.id);
    const quantity = lines.reduce((sum, item) => sum + item.quantity, 0);
    const measured = product.variants?.find((variant) => isMeasuredUnit(variant.unit));
    // A dish with variants, modifiers or a weight to choose opens its page; the others have a stepper
    if (quantity > 0 && countingId === product.id && !needsProductSheet(product)) {
      // Single-variant products: the "+" stops at the available stock
      const stock = product.variants?.length === 1 ? getVariantStock(product.variants[0]) : null;
      return (
        <QuantityStepper
          quantity={quantity}
          removeAtOne
          incrementDimmed={stock !== null && quantity >= stock}
          decrementLabel={text('decrease', { name: product.name })}
          incrementLabel={text('increase', { name: product.name })}
          onDecrement={() => handleDecrement(lines[0])}
          onIncrement={() => cart.start(product)}
          className="absolute bottom-1.5 right-1.5 z-10 bg-surface! shadow-lift"
        />
      );
    }
    const inCart = measured ? formatQuantity(quantity, measured.unit) : String(quantity);
    const count = quantity > 0;
    return (
      <AddButton
        label={count ? text('inCartNamed', { name: product.name, quantity: inCart }) : text('addNamed', { name: product.name })}
        count={count ? inCart : undefined}
        onClick={() => {
          if (!needsProductSheet(product)) {
            setCountingId(product.id);
            if (count) return hapticFeedback('light');
          }
          cart.start(product);
        }}
        className="bottom-1.5 right-1.5"
      />
    );
  };

  const menu = (
    <div className="flex flex-col gap-4">
      {groups.map(([ownName, productsGroup]) => {
        const catName = storeText(ownName, 'otherDishes');
        return (
          <section key={catName} aria-label={catName}>
            {/* The open tab says it already */}
            <h2 className={groups.length > 1 || query ? 'pt-3 text-heading font-extrabold text-fg' : 'sr-only'}>{catName}</h2>
            <ul className="divide-y divide-line">
              {productsGroup.map((product) => {
                const isSoldOut = isProductUnavailable(product, availability);
                const measured = product.variants?.find((variant) => isMeasuredUnit(variant.unit));
                const price = formatMoney(getProductBasePrice(product));
                return (
                  <Offscreen as="li" key={product.id} name={`menu:${product.id}`} estimate={140}>
                    <DishRow
                      name={product.name}
                      note={product.description}
                      price={
                        <>
                          {hasSeveralPrices(product) ? text('priceFrom', { amount: price }) : price}
                          {measured && <span className="text-note font-medium text-fg-muted"> / {unitLabel(measured.unit)}</span>}
                        </>
                      }
                      image={product.image_url}
                      thumbs={product.image_thumb_urls}
                      off={isSoldOut}
                      state={isSoldOut && <SoldOutBadge className="items-start self-start" nextBatch={availability.nextBatch(product.id)} />}
                      onOpen={canOrder && !isSoldOut ? () => cart.openSheet(product) : undefined}
                      control={canOrder && !isSoldOut && dishControl(product)}
                    />
                  </Offscreen>
                );
              })}
            </ul>
          </section>
        );
      })}
    </div>
  );

  return (
    <div className="animate-fade-in">
      {menuSearch !== null ? (
        <div className="flex flex-col px-5 pb-4">
          <h1 className="sr-only">{store.name}</h1>
          <div className="sticky-top z-10 -mx-5 flex items-center gap-1.5 bg-page px-5 pb-2 pt-3.5">
            <RoundButton icon={ArrowLeft} label={t('back')} onClick={closeSearch} className="-ml-3" />
            <SearchField autoFocus value={menuSearch} onChange={setMenuSearch} placeholder={text('menuSearch')} className="min-w-0 flex-1" />
          </div>
          {filteredProducts.length > 0 ? menu : <EmptyState icon={Search} title={text('nothingFound')} text={text('tryOtherWord')} />}
        </div>
      ) : (
        <>
          {/* The photo with the buttons on it: without a photo, only as high as they are */}
          <div className={cx('relative w-full bg-soft', photo ? COVER : 'h-25')}>
            {photo && <img src={photo} alt="" decoding="async" className={cx('size-full object-cover', !store.is_open && 'brightness-80 grayscale')} />}
            <div className="absolute inset-x-4 top-3.5 flex items-center gap-2.5">
              {!isTelegramHost() && <RoundButton icon={ArrowLeft} tone="photo" label={t('back')} onClick={back} />}
              <RoundButton
                icon={Search}
                tone="photo"
                label={text('menuSearch')}
                onClick={() => {
                  setMenuSearch('');
                  window.scrollTo(0, 0);
                }}
                className="ml-auto"
              />
              <FavoriteButton active={isFav} onToggle={toggleFavoriteStore} onPhoto />
            </div>
          </div>

          <div className="relative -mt-7 flex flex-col rounded-t-panel bg-page px-5 pb-4 pt-5">
            <div className="flex items-center gap-3">
              {!photo && realImageUrl(store.logo_url) && <StoreLogo name={store.name} logoUrl={store.logo_url} className="size-12 rounded-control" />}
              <h1 className="min-w-0 flex-1 text-screen font-extrabold break-words text-fg">{store.name}</h1>
              {hasRating && <Rating value={rating} className="text-item" />}
            </div>
            {(store.is_open || store.description) && (
              <p className="mt-1 text-body text-fg-muted">
                {store.is_open && <span className="mr-2 font-bold text-success-soft-fg">{text('open')}</span>}
                {store.description}
              </p>
            )}

            {!store.is_open ? (
              <div className="mt-3.5 flex flex-col gap-3">
                <NightNotice role="status" icon={Clock} title={store.opens_at ? text('opensAt', { time: store.opens_at }) : text('closed')} className="items-center">
                  {text('noOrdersNow')}
                </NightNotice>
                {hasCart && otherStores}
              </div>
            ) : (
              !canOrder && (
                <SoftNotice role="status" icon={Clock} className="mt-3.5">
                  {text('notAcceptingNotice')}
                </SoftNotice>
              )
            )}

            {store.is_open && facts.length > 0 && (
              <dl className="mt-4 mb-1.5 flex flex-wrap gap-x-4 gap-y-2">
                {facts.map((fact) => (
                  <div key={fact.label} className="flex min-w-[88px] flex-1 flex-col-reverse justify-end gap-0.5">
                    <dt className="text-footnote text-fg-muted">{fact.label}</dt>
                    <dd className="text-item font-bold whitespace-nowrap text-fg">{fact.value}</dd>
                  </div>
                ))}
              </dl>
            )}

            {/* The parts of the menu, and the way to the reviews */}
            <nav aria-label={text('storeSections')} className="sticky-top z-20 -mx-5 border-b border-line bg-page">
              <div className="scrollbar-hide flex gap-5.5 overflow-x-auto px-5">
                {[{ id: null, name: text('all') }, ...parentCategories].map((cat) => {
                  const isSelected = selectedParentCategoryId === cat.id;
                  return (
                    <button
                      key={cat.id ?? 'all'}
                      type="button"
                      aria-pressed={isSelected}
                      onClick={() => {
                        if (isSelected) return;
                        selectionChanged();
                        if (cat.id !== null) trackCategory(cat.id);
                        setSelectedParentCategoryId(cat.id);
                        setSelectedSubCategoryId(null);
                      }}
                      className={cx(TAB, isSelected ? 'border-ink font-bold text-fg' : 'border-transparent font-semibold text-fg-muted')}
                    >
                      {cat.name}
                    </button>
                  );
                })}
                <Link to={{ search: `?${reviewsParams}` }} onClick={selectionChanged} className={cx(TAB, 'flex items-center border-transparent font-semibold text-fg-muted')}>
                  {reviewCount > 0 ? text('reviewsCount', { count: store.review_count || reviewCount }) : text('reviews')}
                </Link>
              </div>
            </nav>

            {selectedParentCategoryId && subCategories.length > 0 && (
              <div className={cx(CHIP_ROW, 'pt-3.5')}>
                {subCategories.map((subCat) => {
                  const isSelected = selectedSubCategoryId === subCat.id;
                  return (
                    <Chip
                      key={subCat.id}
                      selected={isSelected}
                      onClick={() => {
                        if (!isSelected) trackCategory(subCat.id);
                        setSelectedSubCategoryId(isSelected ? null : subCat.id);
                      }}
                    >
                      {subCat.name}
                    </Chip>
                  );
                })}
              </div>
            )}

            {menu}

            {/* Wave P: who sells the food (consumer law art. 28-1), opened on demand */}
            {(hasSellerDetails(store.seller) || returnPolicy) && (
              <div className="mt-6 divide-y divide-line rounded-button bg-soft px-4">
                {hasSellerDetails(store.seller) && (
                  <details className="group" data-testid="store-seller">
                    <summary className={SUMMARY}>
                      <StoreIcon aria-hidden="true" className="size-5 shrink-0" />
                      <span className="min-w-0 flex-1 truncate">
                        {t('sellerTitle')}
                        {store.seller.legal_name ? `: ${store.seller.legal_name}` : null}
                      </span>
                      <ChevronDown aria-hidden="true" className="size-5 shrink-0 text-fg-muted transition-transform group-open:rotate-180" />
                    </summary>
                    <SellerInfo seller={store.seller} withTitle={false} showOperator className="bg-transparent! p-0! pb-4!" />
                  </details>
                )}
                {/* Wave Q1: the return and refund terms (the store's own text or the platform default) */}
                {returnPolicy && (
                  <details className="group" data-testid="store-return-policy">
                    <summary className={SUMMARY}>
                      <RotateCcw aria-hidden="true" className="size-5 shrink-0" />
                      <span className="min-w-0 flex-1 truncate">{t('returnPolicyTitle')}</span>
                      <ChevronDown aria-hidden="true" className="size-5 shrink-0 text-fg-muted transition-transform group-open:rotate-180" />
                    </summary>
                    <ReturnPolicyInfo seller={store.seller} className="bg-transparent! p-0! pb-4!" />
                  </details>
                )}
              </div>
            )}
          </div>
        </>
      )}

      {!store.is_open && !hasCart && menuSearch === null && <ActionBar line>{otherStores}</ActionBar>}

      <ReplaceCartDialog pending={cart.pending} onClose={cart.clearPending} />

      {/* The page of a dish: variant, modifiers, weight */}
      <ProductSheet
        isOpen={!!variantModalProduct}
        onClose={() => {
          cart.closeSheet();
          setDismissedTargetId(targetProductId);
        }}
        product={variantModalProduct}
        availability={availability}
        storeName={store.name}
        onAdd={(choice) => {
          if (variantModalProduct) cart.addVariant(variantModalProduct, choice.variant, choice);
        }}
      />
    </div>
  );
}
