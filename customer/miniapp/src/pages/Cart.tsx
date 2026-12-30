import { useState, useEffect, useMemo, useCallback, useRef } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import { isAxiosError } from 'axios';
import { logApiError } from '../lib/apiError';
import { cartLineTotal, quantityOfVariant, useCartStore, type CartItem } from '../store/cartStore';
import { useAddressStore } from '../store/useAddressStore';
import type { Address } from '../store/useAddressStore';
import { hapticFeedback } from '../lib/telegram';
import { platform } from '../platform';
import { selectionChanged } from '../lib/twa';
import { showAlert, showConfirm, showPopup } from '../lib/dialogs';
import { useMainButton } from '../hooks/useMainButton';
import { Button, Card, EmptyState, IconButton, PageHeader, ProductImage, Section, buttonClasses, cx, fieldClass } from '../components/ui';
import { AttemptNotice, type AttemptState } from '../components/catalog/AttemptNotice';
import { OrderPlaced, type AwaitedPayment } from '../components/catalog/OrderPlaced';
import { Money } from '../components/catalog/Money';
import { QuantityStepper } from '../components/catalog/QuantityStepper';
import api from '../services/api';
import { AlertTriangle, Banknote, Bike, ChevronDown, CreditCard, MapPin, MessageSquare, Phone, Pencil, Plus, PlusCircle, RefreshCw, ShoppingBag, Smartphone, Store, Ticket, Trash2, Wallet } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { Link, useNavigate } from 'react-router-dom';
import ProductSheet from '../components/ProductSheet';
import { SellerInfo } from '../components/SellerInfo';
import { DeliveryQuoteNote } from '../components/catalog/DeliveryQuoteNote';
import { PickupTimePicker } from '../components/catalog/PickupTimePicker';
import { SoldOutBadge } from '../components/catalog/SoldOutBadge';
import { useAuthStore } from '../store/authStore';
import { getAddBlockedMessage, getVariantStock } from '../lib/stock';
import { availabilityView, findCartIssues, isProductUnavailable } from '../lib/menuAvailability';
import { addQuantities, formatQuantity, isMeasuredUnit, subtractQuantities, unitLabel } from '../lib/quantity';
import { toOrderModifiers } from '../lib/modifiers';
import { toOrderCombo } from '../lib/combo';
import { leaveAttempt, mayLeaveAttempt, recoverAttempt, sendOrder, type PlacedOrder } from '../lib/checkoutAttempt';
import { checkoutTexts } from '../i18n/extra/checkout';
import { currentLines } from '../lib/cartPricing';
import { checkoutErrorCode, checkoutErrorCodeOfQuote, describeOrderFailure, refusalReasonOf } from '../lib/orderErrors';
import { track, type CheckoutErrorCode } from '../lib/analytics';
import { useTrackOnce } from '../hooks/useAnalytics';
import { useAddToCart } from '../hooks/useAddToCart';
import { useDeliveryQuote } from '../hooks/useDeliveryQuote';
import { useCheckoutPreview, type CheckoutPreviewRequest, type PreviewRefusal } from '../hooks/useCheckoutPreview';
import { useDebouncedValue } from '../hooks/useDebouncedValue';
import { useMenuAvailability } from '../hooks/useMenuAvailability';
import { getAllowedPaymentMethods, getAvailableOrderTypes, pickOrderType, pickPaymentMethod } from '../lib/checkout';
import type { CartOrderType, CartPaymentMethod } from '../lib/checkout';
import { formatMoney } from '../lib/format';
import { isAcceptingOrders } from '../lib/marketplace';
import { getPaymentMethodLabel } from '../lib/paymentMethod';
import { nearestBranchId, openBranches, pickupBranchHint } from '../lib/pickupBranch';
import { useBackLayer, useOffline } from '../platform/hooks';
import { useLanguageStore, type TranslationKey } from '../store/languageStore';
import { parseAmount, toAmount } from '../lib/money';
import { cartLineTitles } from '../lib/cartLineTitle';
import { DEFAULT_STORE_ADDRESS, getProductBasePrice, getStoreInfo, parsePrice } from '../lib/catalog';
import { ORDERS_KEY } from '../hooks/useOrders';
import AddressLocationField from '../features/address/AddressLocationField';
import { AddressText } from '../features/address/AddressText';
import { isOnAnyBranch, toLatLng } from '../features/address/coordinates';
import type { AddressLocationValue, LatLng } from '../features/address/types';
import type { ApiErrorBody, ApiResponse, BranchSummary, Product, PromoValidation, StoreCatalog, StoreCatalogStore, StoreListItem, StoreSeller } from '../types';

const NO_PRODUCTS: Product[] = [];
const CART_SETTLE_MS = 400;

// The promo code the customer applied. What it takes off is never computed here: the discount on screen is the one of
// the server's preview of this cart (its cap and minimum included), asked again whenever the cart changes
interface AppliedPromo {
  // The code string is what we send as `promo_code` when placing the order
  code: string;
  type: string;
  amount: number;
  description?: string;
}

// An order that is over: found again after a lost answer, it is not shown as just accepted
// Over: such an order is not shown as just placed
const OVER_STATUSES = ['delivered', 'canceled', 'rejected', 'refunded'];
const nothing = () => {};

const ORDER_TYPE_TABS: ReadonlyArray<{ type: CartOrderType; labelKey: TranslationKey; icon: LucideIcon }> = [
  { type: 'delivery', labelKey: 'delivery', icon: Bike },
  { type: 'pickup', labelKey: 'pickup', icon: Store },
];

const PAYMENT_ICONS: Record<CartPaymentMethod, LucideIcon> = {
  naqd: Banknote,
  click: CreditCard,
  payme: Smartphone,
  paylov: CreditCard,
  keshbek: Wallet,
};

// The address form of the cart: the location (text + pin) plus the few extra fields it asks for
interface AddressDraft extends AddressLocationValue {
  title: string;
  apartment: string;
  floor: string;
}

// The title of a new address is filled in when it is saved (in the customer's language)
const EMPTY_ADDRESS_DRAFT: AddressDraft = {
  title: '',
  address: '',
  lat: null,
  lng: null,
  apartment: '',
  floor: '',
};

// Never invent an order number: use what the server sent, else the start of the order uuid, else nothing.
function getOrderDisplayNumber(order: PlacedOrder): string {
  if (order.order_number !== undefined && order.order_number !== null && String(order.order_number).trim() !== '') {
    return String(order.order_number);
  }
  const uuid = order.order_uuid || order.uuid;
  return uuid ? uuid.substring(0, 8) : '';
}

export default function Cart() {
  const { t } = useLanguageStore();
  const queryClient = useQueryClient();
  const navigate = useNavigate();
  const { user } = useAuthStore();
  const { items, storeName, storeAddress, updateQuantity, removeItem, clearCart, refreshLines } = useCartStore();
  const { addresses, selectedAddressId, setSelectedAddressId, addAddress, updateAddress } = useAddressStore();
  const balance = user?.balance;

  const [deliveryNote, setDeliveryNote] = useState('');
  // The customer's own pick; null until they pick one (the method actually used is effectivePaymentMethod)
  const [chosenPaymentMethod, setChosenPaymentMethod] = useState<CartPaymentMethod | null>(null);
  const [promoCodeInput, setPromoCodeInput] = useState('');
  const [activePromo, setActivePromo] = useState<AppliedPromo | null>(null);
  const [promoError, setPromoError] = useState('');
  // The promo code and the courier note are one compact row each; they open on tap
  const [promoOpen, setPromoOpen] = useState(false);
  const [noteOpen, setNoteOpen] = useState(false);

  // The upsell catalog of the store it was fetched for, so a different store's products are never shown
  // Wave P: the menu's store also says who sells the food (`seller`), shown before payment
  const [catalog, setCatalog] = useState<{ storeId: string; products: Product[]; accepting: boolean; seller: StoreSeller | null; store: StoreCatalogStore | null } | null>(null);
  const [catalogReload, setCatalogReload] = useState(0); // bumped when the menu may have changed under the cart
  // The store whose menu could not be loaded: until it has, the prices of the cart are not checked and nothing is ordered
  const [catalogFailedFor, setCatalogFailedFor] = useState<string | null>(null);

  // The customer's own pick (the way actually used is deliveryMethod, which only ever is one the store takes)
  // null until the customer picks one themselves: the cart then starts with delivery, or with pickup for a store opened
  // from the pickup list of the out-of-area screen (startsAsPickup below). Their own pick is never overwritten
  const [chosenOrderType, setChosenOrderType] = useState<CartOrderType | null>(null);
  const [listedBranches, setListedBranches] = useState<BranchSummary[]>([]);
  // Every branch of every store: a saved address sitting exactly on one of them is a leftover of the old cart
  // copying the restaurant's coordinates into hand-typed addresses (see isOnAnyBranch)
  const [branchPoints, setBranchPoints] = useState<LatLng[]>([]);
  const [selectedBranchId, setSelectedBranchId] = useState<number | null>(null);
  // P6-34: a pickup for later (a slot's `at`); null: as soon as possible
  const [pickupAt, setPickupAt] = useState<string | null>(null);
  // ...and how that time reads ("Bugun, 18:30"), for the summary
  const [pickupLabel, setPickupLabel] = useState<string | null>(null);
  // The store's own delivery fee: only used for a store that has drawn no delivery zones (the quote prices the others)
  const [storeDeliveryFee, setStoreDeliveryFee] = useState(0);

  // The cart's store as GET /stores?for=checkout lists it (the stores that deliver to the selected address)
  const [listedStore, setListedStore] = useState<StoreListItem | null>(null);
  // Round X2: the store the checkout list answered without: it does not deliver to the selected address (pickup only)
  const [unlistedStoreId, setUnlistedStoreId] = useState<string | null>(null);

  const [showAddressForm, setShowAddressForm] = useState(false);
  const [editingAddressId, setEditingAddressId] = useState<number | null>(null);
  const [addressDraft, setAddressDraft] = useState<AddressDraft>(EMPTY_ADDRESS_DRAFT);
  const patchAddressDraft = useCallback((patch: Partial<AddressDraft>) => {
    setAddressDraft((prev) => ({ ...prev, ...patch }));
  }, []);

  const { offline } = useOffline();
  const [isOrdering, setIsOrdering] = useState(false);
  const orderingRef = useRef(false);
  // The page has shown an order (a press before the next render must not send another), or is gone
  const doneRef = useRef(false);
  const tx = checkoutTexts.use();
  // What is known of an order that was sent and not answered (lib/checkoutAttempt.ts)
  const [attemptState, setAttemptState] = useState<AttemptState | null>(null);
  // ... and nobody can say more of it: a new order may be begun without waiting for that
  const [canLeaveAttempt, setCanLeaveAttempt] = useState(false);
  const [orderSuccess, setOrderSuccess] = useState(false);
  const [successOrderNumber, setSuccessOrderNumber] = useState('');
  // An online order that was placed but is not paid yet: the confirmation says so and offers to pay
  const [awaitedPayment, setAwaitedPayment] = useState<AwaitedPayment | null>(null);
  // Nothing on the screen changes the order while it is being sent; in the installed app the back button waits too
  useBackLayer(isOrdering, nothing);

  // Scroll to top on mount
  useEffect(() => {
    window.scrollTo({ top: 0, behavior: 'instant' });
  }, []);

  const cartStoreId = items[0]?.storeId;
  // The cart once it stayed put for a moment: the store and its menu are asked again after a change of the cart (the
  // store may have switched a payment or order type off, a price may have changed), once per burst of +/- taps
  const settledItems = useDebouncedValue(items, CART_SETTLE_MS);

  // The pin of the address the marketplace is narrowed to (the selected one, else the first), as it is saved: the
  // checkout list is asked for it, as the marketplace lists are
  const activeAddress = addresses.find(a => a.id === selectedAddressId) ?? addresses[0];
  const selectedPin = toLatLng(activeAddress?.lat, activeAddress?.lng);
  const pinLat = selectedPin?.lat ?? null;
  const pinLng = selectedPin?.lng ?? null;

  // Fetch store branches on mount and after the cart changed (settled, not on every tap)
  useEffect(() => {
    if (cartStoreId !== undefined) {
      const storeId = cartStoreId;
      // Round X2: with the pin of the selected address the list holds the stores that deliver there; a cart whose store
      // is not among them is a pickup from a store out of reach (its branches then come from its menu, below)
      const point = pinLat !== null && pinLng !== null ? { lat: pinLat, lng: pinLng } : {};
      // for=checkout: the backend's nginx serves this read from the pool the order is placed in, not the capped
      // marketplace one (the branches for pickup and the payment methods come from here; docs/OPERATIONS.md §14)
      api.get<ApiResponse<StoreListItem[]>>('/stores', { params: { for: 'checkout', ...point } }).then(res => {
        if (res.data?.success) {
          const stores = res.data.data;
          setBranchPoints(stores.flatMap(s => (s.branches ?? []).flatMap(b => toLatLng(b.latitude, b.longitude) ?? [])));

          const matchedStore = stores.find(s => s.id.toString() === storeId);
          setUnlistedStoreId(matchedStore ? null : storeId);
          if (matchedStore) {
            setListedStore(matchedStore);
            if (matchedStore.branches) {
              setListedBranches(matchedStore.branches);
              // Keep the branch the customer picked for pickup; only fall back to the first one that is open
              setSelectedBranchId(current =>
                matchedStore.branches.some(b => b.id === current) ? current : (openBranches(matchedStore.branches)[0]?.id ?? null)
              );
            }
            const rawFee = matchedStore.delivery_fee !== undefined && matchedStore.delivery_fee !== null
              ? matchedStore.delivery_fee
              : (matchedStore.payment_settings?.delivery_fee !== undefined ? parsePrice(matchedStore.payment_settings.delivery_fee) : NaN);
            setStoreDeliveryFee(isNaN(rawFee) ? 0 : rawFee);
          }
        }
      }).catch(err => {
        logApiError('Failed to fetch store branches', err);
      });
    }
  }, [cartStoreId, settledItems, pinLat, pinLng]);

  // Round X2: the checkout list (narrowed by the branches' delivery radius) answered without the cart's store. Its
  // menu's store carries the same branches and payment settings, so the cart reads the store from there. Whether
  // delivery is really out of reach is the server's delivery rule to say, not this list (isOutOfArea below)
  const isUnlisted = unlistedStoreId !== null && unlistedStoreId === cartStoreId;
  const unlistedStore = isUnlisted && catalog !== null && catalog.storeId === cartStoreId ? catalog.store : null;
  const storeDetail: Pick<StoreListItem, 'payment_settings' | 'is_order_locked' | 'min_order'> | null = unlistedStore ?? listedStore;
  const storeBranches = useMemo(() => (unlistedStore ? unlistedStore.branches ?? [] : listedBranches), [unlistedStore, listedBranches]);
  // Where such a pickup starts: the branch the pickup list named for the store (its nearest one that is open), else the
  // open branch nearest to the pin
  const pickupStartBranchId = useMemo(() => {
    if (unlistedStore === null || cartStoreId === undefined) return null;
    const hinted = pickupBranchHint(cartStoreId);
    if (hinted !== null && openBranches(storeBranches).some(b => b.id === hinted)) return hinted;
    return nearestBranchId(storeBranches, pinLat !== null && pinLng !== null ? { lat: pinLat, lng: pinLng } : null);
  }, [unlistedStore, cartStoreId, storeBranches, pinLat, pinLng]);

  // What the store takes at checkout, by the rules of the server. Until the store has loaded its settings are read as
  // "nothing set up" (cash, delivery and pickup), which is what the server assumes for a store without settings.
  const availablePaymentMethods = useMemo<CartPaymentMethod[]>(
    () => getAllowedPaymentMethods(storeDetail?.payment_settings, balance),
    [storeDetail, balance]
  );
  const storeOrderTypes = useMemo<CartOrderType[]>(
    () => getAvailableOrderTypes(storeDetail?.payment_settings),
    [storeDetail]
  );

  // Fetch the store's menu: the current prices of the cart lines, their stock and the upsell. Again after the cart
  // changed (settled) and when the menu may have changed (catalogReload)
  useEffect(() => {
    if (cartStoreId !== undefined) {
      const storeId = cartStoreId;
      api.get<ApiResponse<StoreCatalog>>(`/catalog?store_id=${storeId}`).then(res => {
        if (res.data?.success) {
          // Wave M2: the menu's store says whether it takes orders now (open, not locked, reachable)
          setCatalog({ storeId, products: res.data.data.products || [], accepting: isAcceptingOrders(res.data.data.store), seller: res.data.data.store?.seller ?? null, store: res.data.data.store ?? null });
          setCatalogFailedFor(null);
        } else {
          setCatalogFailedFor(storeId);
        }
      }).catch(err => {
        logApiError('Failed to fetch store products for upsell', err);
        setCatalogFailedFor(storeId);
      });
    }
  }, [cartStoreId, settledItems, catalogReload]);

  // Cart items carry no stock info: look the variant up in the store catalog fetched above.
  const findCatalogVariant = (productId: number, variantId?: string) =>
    storeProducts.find(p => p.id === productId)?.variants?.find(v => v.uuid === variantId);

  // The menu of the cart's store; null until it has loaded (nothing is judged against a menu that is not there)
  const loadedProducts = catalog && catalog.storeId === cartStoreId ? catalog.products : null;
  const storeProducts = loadedProducts ?? NO_PRODUCTS;
  const titles = useMemo(() => {
    const sizes = new Map(storeProducts.map((product) => [product.id, product.variants?.length]));
    return cartLineTitles(items, (item) => sizes.get(item.productId));
  }, [items, storeProducts]);
  const titleOf = (item: CartItem) => titles.get(item.id) ?? item.name;
  // Audit au4 F5: the saved prices of the cart are only a guess until the menu has loaded, so no order before it has
  const isMenuReady = loadedProducts !== null;
  const isMenuFailed = !isMenuReady && cartStoreId !== undefined && catalogFailedFor === cartStoreId;

  // The lines at the loaded menu's prices (what the server charges); the saved prices until the menu has loaded
  const pricedItems = useMemo(() => currentLines(items, loadedProducts), [items, loadedProducts]);
  const pricedLineOf = (itemId: string) => pricedItems.find((line) => line.id === itemId);
  const subtotal = pricedItems.reduce((sum, line) => sum + cartLineTotal(line), 0);

  // Analytics (wave P): the cart was opened (once per visit, with the prices it was opened with). Pieces counted as the
  // cart counts them: a weighed line is one dish
  const cartPieces = Math.round(items.reduce((sum, item) => sum + (isMeasuredUnit(item.unit) ? 1 : item.quantity), 0));
  useTrackOnce(cartStoreId !== undefined ? 'cart' : null, () => {
    if (cartStoreId !== undefined) track('cart_view', { store_id: Number(cartStoreId), props: { items: cartPieces, value: subtotal } });
  });

  // What the store cannot offer now (stop-list, sold-out batches): kept current by events and polling. The branch that
  // cooks the order decides, so the view narrows to it once it is known (the delivery quote's, or the pickup branch)
  const { branches: availabilityBranches, refetch: refetchAvailability } = useMenuAvailability(cartStoreId);

  // The map point of a saved address, or null when it has none that can be trusted
  const getAddressPoint = (address: Address): LatLng | null => {
    const point = toLatLng(address.lat, address.lng);
    return point && !isOnAnyBranch(point, branchPoints) ? point : null;
  };

  const closeAddressForm = () => {
    setShowAddressForm(false);
    setEditingAddressId(null);
    setAddressDraft(EMPTY_ADDRESS_DRAFT);
  };

  const openNewAddressForm = () => {
    hapticFeedback('medium');
    setEditingAddressId(null);
    setAddressDraft(EMPTY_ADDRESS_DRAFT);
    setShowAddressForm(true);
  };

  // Editing is also how an address without a (trustworthy) map point gets one: the pin starts empty for it
  const openEditAddressForm = (address: Address) => {
    hapticFeedback('light');
    const point = getAddressPoint(address);
    setEditingAddressId(address.id);
    setAddressDraft({
      title: address.title,
      address: address.address,
      lat: point?.lat ?? null,
      lng: point?.lng ?? null,
      apartment: address.apartment ?? '',
      floor: address.floor ?? '',
    });
    setShowAddressForm(true);
  };

  const draftPoint = toLatLng(addressDraft.lat, addressDraft.lng);
  const canSaveAddress = addressDraft.address.trim() !== '' && draftPoint !== null;

  const handleSaveAddress = () => {
    if (!canSaveAddress || draftPoint === null) return;
    hapticFeedback('medium');

    const fields = {
      title: addressDraft.title.trim() || t('cartNewAddress'),
      address: addressDraft.address.trim(),
      lat: draftPoint.lat,
      lng: draftPoint.lng,
      apartment: addressDraft.apartment.trim(),
      floor: addressDraft.floor.trim(),
    };

    if (editingAddressId !== null) {
      updateAddress(editingAddressId, fields);
      setSelectedAddressId(editingAddressId);
    } else {
      const newId = Date.now();
      addAddress({ id: newId, ...fields, is_default: false });
      setSelectedAddressId(newId);
    }
    closeAddressForm();
  };

  const applyPromoCode = async (code: string) => {
    hapticFeedback('medium');
    if (!code.trim() || items.length === 0) return;

    try {
      const storeId = parseInt(items[0].storeId);
      const res = await api.post<ApiResponse<PromoValidation>>('/promo/validate', {
        code: code,
        store_id: storeId,
        subtotal,
      });

      if (res.data?.success) {
        const promoData = res.data.data;
        setActivePromo({
          // Keep the code string: the order is sent with `promo_code` and the server recomputes the discount
          code: typeof promoData.code === 'string' && promoData.code.trim() ? promoData.code.trim() : code.trim(),
          type: String(promoData.type ?? ''),
          amount: parseAmount(promoData.amount) ?? 0,
          description: promoData.description
        });
        setPromoError('');
        setPromoCodeInput('');
      }
    } catch (err) {
      logApiError('Failed to apply promo code:', err);
      const errorMsg = (isAxiosError<ApiErrorBody>(err) && err.response?.data?.message) || t('cartPromoInvalid');
      setPromoError(errorMsg);
      setActivePromo(null);
    }
  };

  const removePromoCode = () => {
    hapticFeedback('light');
    setActivePromo(null);
  };

  // The server decides whether the store can take orders (debt / finance status): `is_order_locked` on the
  // public store. A missing field (older backend) means not locked.
  const isStoreLocked = storeDetail?.is_order_locked === true;
  // Wave M2: the store is closed or cannot be reached now (`accepting_orders` false on its menu): no order until it is
  const isNotAccepting = !isStoreLocked && catalog !== null && catalog.storeId === cartStoreId && !catalog.accepting;
  const selectedBranch = storeBranches.find(b => b.id === selectedBranchId) || storeBranches.find(b => b.id === pickupStartBranchId) || openBranches(storeBranches)[0];
  // The map opens at the restaurant until the customer has dropped a pin (a view only, never saved as an address)
  const mapFallbackCenter = toLatLng(selectedBranch?.latitude, selectedBranch?.longitude);

  // Delivery orders are routed to a branch (and priced) by their coordinates, so we need real ones.
  const selectedAddress = addresses.find(a => a.id === selectedAddressId);
  const deliveryPoint = selectedAddress ? getAddressPoint(selectedAddress) : null;
  const hasDeliveryLocation = deliveryPoint !== null;

  // What delivery to the address costs, the minimum order and the time: asked from the server (GET /delivery/quote), which
  // prices the order the same way when it is placed. A store without zones keeps its own fee and the radius rule.
  // A store opened from the pickup list of the out-of-area screen starts as a pickup until the checkout list says it
  // delivers to the address after all; any other cart starts with delivery
  const isListed = listedStore !== null && listedStore.id.toString() === cartStoreId && !isUnlisted;
  const startsAsPickup = cartStoreId !== undefined && !isListed && pickupBranchHint(cartStoreId) !== null;
  const wantedOrderType: CartOrderType = chosenOrderType ?? (startsAsPickup ? 'pickup' : 'delivery');
  // For an unlisted store the quote is asked whatever the customer picked: it is the server's own delivery rule (the one
  // the order is routed by), and it decides whether delivery is on offer at all
  const quote = useDeliveryQuote({
    storeId: cartStoreId,
    point: deliveryPoint,
    subtotal,
    enabled: !isStoreLocked && (isUnlisted || pickOrderType(storeOrderTypes, wantedOrderType) === 'delivery'),
  });
  // Round X2: delivery is out of reach only when the server's delivery rule says so too. A store with delivery zones
  // is routed by its zones, whatever its branches' radius (CreateOrderAction): the quote answers for it. A store
  // without zones delivers by the radius, which is what the list answered by. While the quote is not known (still
  // asked, failed, no pin) delivery is not taken away: the server has the last word when the order is placed
  const isOutOfArea = unlistedStore !== null && ((quote.status === 'refused' && !quote.storeClosed) || quote.status === 'unconfigured');
  const availableOrderTypes = useMemo<CartOrderType[]>(
    () => storeOrderTypes.filter(type => !isOutOfArea || type !== 'delivery'),
    [storeOrderTypes, isOutOfArea]
  );
  // How the order is placed: the customer's pick while the store takes it, else the other way. Null when the store
  // takes neither, and then no order can be placed.
  const deliveryMethod = pickOrderType(availableOrderTypes, wantedOrderType);
  const quoted = quote.status === 'ready' ? quote.quote : null;
  const isQuoteBlocking = deliveryMethod === 'delivery' && hasDeliveryLocation && (quote.status === 'loading' || quote.status === 'refused' || quote.status === 'error');
  // The delivery fee as the quote says it: shown until the preview of the whole order has answered
  const quotedDeliveryFee = deliveryMethod !== 'delivery' ? 0 : quoted ? toAmount(quoted.delivery_price) : quote.status === 'unconfigured' ? storeDeliveryFee : 0;

  // What the menu cannot offer now, as the branch that will cook the order sees it (every branch before it is known)
  const menuBranchId = deliveryMethod === 'delivery' ? quoted?.branch.id : deliveryMethod === 'pickup' ? selectedBranch?.id : undefined;
  const availability = useMemo(() => availabilityView(availabilityBranches, menuBranchId), [availabilityBranches, menuBranchId]);
  const issues = useMemo(() => findCartIssues(items, loadedProducts, availability), [items, loadedProducts, availability]);
  const issueOf = (itemId: string) => issues.find((issue) => issue.item.id === itemId);
  const hasIssues = issues.length > 0;
  // A changed price is accepted with one tap; everything else needs the line out of the cart
  const lineProblems = issues.filter((issue) => issue.problem !== 'price_changed');
  const priceChanges = issues.filter((issue) => issue.problem === 'price_changed');

  // The lines as POST /orders (and its preview) take them. Prices are never sent: the server prices every line itself
  const orderItems = useMemo(() => items.map(item => ({
    variant_id: item.variantId || item.id, // Must be UUID
    quantity: item.quantity, // a fraction for an item sold by weight (0.5 kg)
    // The chosen modifiers: [{id: uuid, quantity}]
    ...(item.modifiers && item.modifiers.length > 0 ? { modifiers: toOrderModifiers(item.modifiers) } : {}),
    // P6-31: a combo's picks (the server prices them and checks them again)
    ...(item.combo && item.combo.length > 0 ? { combo: toOrderCombo(item.combo) } : {}),
  })), [items]);

  // Audit au4 F1/F4: what the order costs is asked from the server (POST /orders/preview: the same code that places the
  // order): the packaging lines, the promo code with its cap, the delivery fee and the total. Not asked for a cart
  // that cannot be ordered anyway (the store is closed, a dish is sold out, no address or branch yet).
  const canPreview = cartStoreId !== undefined && items.length > 0 && deliveryMethod !== null && !isStoreLocked && !isNotAccepting
    && lineProblems.length === 0
    && (deliveryMethod === 'delivery' ? deliveryPoint !== null && quote.status !== 'refused' : selectedBranch !== undefined);
  const previewRequest: CheckoutPreviewRequest | null = canPreview && deliveryMethod !== null ? {
    store_id: parseInt(cartStoreId),
    items: orderItems,
    type: deliveryMethod,
    branch_id: deliveryMethod === 'pickup' ? selectedBranch?.id ?? null : null,
    latitude: deliveryMethod === 'delivery' ? deliveryPoint?.lat ?? null : null,
    longitude: deliveryMethod === 'delivery' ? deliveryPoint?.lng ?? null : null,
    promo_code: activePromo?.code ?? null,
    ...(deliveryMethod === 'pickup' && pickupAt ? { pickup_at: pickupAt } : {}),
  } : null;
  // A preview the server refused says what to do about it: a promo code that no longer applies to this cart is dropped
  // (with the server's sentence), a menu or a delivery quote that may be out of date is asked for again
  const retryQuote = quote.retry;
  const onPreviewRefused = useCallback((refusal: PreviewRefusal) => {
    if (refusal.promoMessage !== null) {
      setActivePromo(null);
      setPromoError(refusal.promoMessage);
    }
    if (refusal.refreshMenu) {
      setCatalogReload((count) => count + 1);
      void refetchAvailability();
    }
    if (refusal.refreshQuote) retryQuote();
  }, [refetchAvailability, retryQuote]);
  const preview = useCheckoutPreview(previewRequest, onPreviewRefused);
  const priced = preview.status === 'ready' ? preview.preview : null;
  const previewRefusal = preview.status === 'refused' ? preview.refusal : null;

  // The figures of the summary: the server's once it has answered. The total is never guessed: null until then
  const shownSubtotal = priced ? toAmount(priced.subtotal) : subtotal;
  const discountAmount = priced ? toAmount(priced.discount) : null;
  const deliveryFee = priced ? toAmount(priced.delivery_price) : quotedDeliveryFee;
  const packagingLines = priced?.packaging_lines ?? [];
  const total = priced ? toAmount(priced.total) : null;

  // The zone's minimum replaces the store's for a delivery; a store without zones, and pickup, keep the store's. The
  // preview says the same about the order as it would be placed
  const storeMinOrder = storeDetail?.min_order !== undefined && storeDetail?.min_order !== null ? storeDetail.min_order : 0;
  const isBelowPreviewMinimum = priced !== null && priced.meets_min_order === false;
  const minOrderLimit = isBelowPreviewMinimum ? toAmount(priced.min_order_amount) : deliveryMethod === 'delivery' && quoted ? toAmount(quoted.min_order_amount) : storeMinOrder;
  const isMinOrderNotMet = isBelowPreviewMinimum || (deliveryMethod === 'delivery' && quoted ? quoted.meets_min_order === false : subtotal < storeMinOrder);
  // The sum may be named: the server's for this very cart, or the store's once no zone can have another. While the quote
  // is asked for, or failed, the zone's minimum is not known (and the order waits for the quote anyway)
  const isMinOrderKnown = isBelowPreviewMinimum || !isQuoteBlocking;

  // Dishes of the same restaurant offered below the list; the product sheet opens for the ones with choices
  const upsell = useAddToCart({ storeInfoOf: () => getStoreInfo({ name: storeName, address: storeAddress }), availability });
  const inCartProductIds = items.map(item => item.productId);
  const upsellRecommendations = storeProducts
    .filter(p => !inCartProductIds.includes(p.id) && p.variants && p.variants.length > 0 && !isProductUnavailable(p, availability))
    .slice(0, 3);

  // Cashback pays for the whole order or not at all; a choice that is no longer possible (store settings changed,
  // cart grew past the balance) quietly becomes the first method that is. Null when nothing can be paid with.
  // Audit au4 F1: checked against the server's total (packaging included), the one the order is charged. While it is
  // being asked for, against the dishes and the delivery fee (nothing can be ordered until it has answered)
  const isKeshbekAffordable = balance !== undefined && balance >= (total ?? Math.max(0, subtotal + quotedDeliveryFee));
  const effectivePaymentMethod = pickPaymentMethod(availablePaymentMethods, chosenPaymentMethod, isKeshbekAffordable);

  // No order without the menu's current prices (F5) and the server's total (F1): each shows a retry when it failed.
  // (A cart the total is not even asked for is stopped by its own reason above, or by the press itself.)
  const isOrderDisabled = isOrdering || offline || attemptState === 'checking' || isMinOrderNotMet || isStoreLocked || isNotAccepting || hasIssues || isQuoteBlocking
    || deliveryMethod === null || effectivePaymentMethod === null
    || (deliveryMethod === 'delivery' && !hasDeliveryLocation)
    || !isMenuReady || (canPreview && priced === null);

  // The menu may have changed under the cart (the server said so, or something sold out): ask for it again
  const refreshMenu = useCallback(() => {
    setCatalogFailedFor(null);
    setCatalogReload((count) => count + 1);
    void refetchAvailability();
  }, [refetchAvailability]);

  const removeUnavailableLines = () => {
    hapticFeedback('medium');
    lineProblems.forEach((issue) => removeItem(issue.item.id));
  };

  const acceptNewPrices = () => {
    hapticFeedback('medium');
    const changed = new Set(priceChanges.map((issue) => issue.item.id));
    refreshLines(pricedItems.filter((line) => changed.has(line.id)));
  };

  // The order as this cart would send it now; null: something it needs is not known yet
  const orderPayload = () => {
    if (items.length === 0 || priced === null || deliveryMethod === null || effectivePaymentMethod === null) return null;
    return {
      store_id: parseInt(items[0].storeId),
      items: orderItems,
      type: deliveryMethod, // 'delivery' or 'pickup'
      payment_method: effectivePaymentMethod === 'naqd' ? 'cash' : effectivePaymentMethod,
      notes: deliveryNote.trim() ? deliveryNote : null,
      // The server computes the discount itself from the promo code
      promo_code: activePromo?.code ?? null,

      // Conditional fields based on deliveryMethod
      branch_id: deliveryMethod === 'pickup' ? (selectedBranch ? selectedBranch.id : null) : null,
      address: deliveryMethod === 'delivery' ? (selectedAddress?.address || "") : null,
      latitude: deliveryMethod === 'delivery' ? deliveryPoint?.lat ?? null : null,
      longitude: deliveryMethod === 'delivery' ? deliveryPoint?.lng ?? null : null,
      // Audit au4 F3: the apartment and floor of the address (the courier reads them after the address)
      ...(deliveryMethod === 'delivery' && selectedAddress?.apartment?.trim() ? { apartment: selectedAddress.apartment.trim() } : {}),
      ...(deliveryMethod === 'delivery' && selectedAddress?.floor?.trim() ? { floor: selectedAddress.floor.trim() } : {}),
      // P6-34: the pickup time the customer picked (the server checks it again)
      ...(deliveryMethod === 'pickup' && pickupAt ? { pickup_at: pickupAt } : {}),
      // Audit au4 F1/F5: the total on screen (the server's preview). The server refuses to place the order at another
      // total (422 total_changed) and always charges its own
      expected_total: priced.total,
    };
  };

  // The order exists: the confirmation takes the cart's place
  const showPlaced = (order: PlacedOrder, { emptied }: { emptied: boolean }) => {
    doneRef.current = true;
    // Analytics: the order the server made (it checks the uuid is this customer's own order)
    const placedUuid = order.order_uuid || order.uuid;
    if (placedUuid) track('order_placed', { props: { order_uuid: placedUuid } });
    setSuccessOrderNumber(getOrderDisplayNumber(order));
    // The customer's own channel brings no event for an order they placed: without this, a cached list of their
    // orders (refreshed slowly while the socket is up) could miss the new one when they go to look at it
    void queryClient.invalidateQueries({ queryKey: ORDERS_KEY });
    // Audit au4 F2: placed, but not paid yet (the payment page may be closed before paying): the confirmation
    // says the payment is awaited and can open the payment page again
    setAwaitedPayment(order.payment_url && placedUuid ? { orderUuid: placedUuid, expiresAt: order.payment_expires_at ?? null } : null);
    setAttemptState(null);
    setOrderSuccess(true);
    if (emptied) clearCart();
  };

  // Found late, and over by now: it is in the orders, and what is in the cart was not ordered. false: it is not over
  const showOver = (order: PlacedOrder): boolean => {
    if (!order.status || !OVER_STATUSES.includes(order.status)) return false;
    doneRef.current = true;
    setAttemptState(null);
    void queryClient.invalidateQueries({ queryKey: ORDERS_KEY });
    void showAlert(checkoutTexts.get('attemptClosed'));
    navigate('/orders');
    return true;
  };

  // An order whose answer was lost turned out to be there. Its payment page is not opened by itself: what the person
  // has in the cart now may be something else, and then the order is said to be as it was first sent
  const showEarlier = ({ order, sameItems, changed }: { order: PlacedOrder; sameItems: boolean; changed: boolean }) => {
    if (showOver(order)) return;
    showPlaced(order, { emptied: sameItems });
    if (changed) void showAlert(checkoutTexts.get(sameItems ? 'attemptAsSent' : 'attemptEarlier'));
  };

  // What became of an order that was sent and not answered: asked when the cart opens (the app may have been closed in
  // between), when the app comes back to the front and when the connection does. Nothing is asked when there is none
  const recover = async () => {
    // A press asks for itself, and a page that is gone cannot show what it found: the next visit asks again
    const busy = () => orderingRef.current || doneRef.current;
    if (busy()) return;
    // One look at a time; asked for again meanwhile (the connection came back), it is repeated if it brought nothing
    if (lookingRef.current) {
      lookingRef.current = 'again';
      return;
    }
    lookingRef.current = 'once';
    let waited = false;
    const outcome = await recoverAttempt(
      () => orderItemsRef.current,
      () => {
        waited = true;
        setAttemptState('checking');
      },
      { busy, body: () => orderPayloadRef.current() },
    );
    const again = (lookingRef.current as 'once' | 'again') === 'again';
    lookingRef.current = null;
    if (outcome?.kind === 'earlier') return showEarlier(outcome);
    if (busy()) return;
    if (again && outcome?.kind === 'unsure') return void recoverRef.current();
    setCanLeaveAttempt(mayLeaveAttempt());
    if (outcome) setAttemptState(outcome.kind);
    else if (waited) setAttemptState(null);
  };
  const recoverRef = useRef(recover);
  const lookingRef = useRef<'once' | 'again' | null>(null);
  const orderItemsRef = useRef(orderItems);
  const orderPayloadRef = useRef(orderPayload);
  useEffect(() => {
    recoverRef.current = recover;
    orderItemsRef.current = orderItems;
    orderPayloadRef.current = orderPayload;
  });

  // The server cannot say what became of the earlier order: another one is the person's own decision
  const askForNew = async (): Promise<boolean> => {
    const answer = await showPopup({
      title: checkoutTexts.get('attemptAskTitle'),
      message: checkoutTexts.get('attemptAsk'),
      buttons: [
        { id: 'orders', text: checkoutTexts.get('attemptAskOrders') },
        { id: 'new', text: checkoutTexts.get('attemptAskNew') },
      ],
    });
    if (answer === 'orders') navigate('/orders');
    return answer === 'new';
  };
  const leaveEarlier = async () => {
    if (orderingRef.current || !(await askForNew()) || orderingRef.current) return;
    if (await leaveAttempt()) setAttemptState(null);
    else void showAlert(checkoutTexts.get('attemptElsewhere'));
  };

  useEffect(() => {
    doneRef.current = false;
    const look = () => void recoverRef.current();
    look();
    const { onActivated, onForeground } = platform.lifecycle();
    const stops = [onActivated(look), onForeground(look)];
    window.addEventListener('online', look);
    return () => {
      doneRef.current = true;
      stops.forEach((stop) => stop());
      window.removeEventListener('online', look);
    };
  }, []);

  const handlePlaceOrder = async () => {
    // One order per press: a second tap (or a second MainButton event) while the first is being sent is dropped
    if (items.length === 0 || orderingRef.current || doneRef.current) return;

    // Analytics (wave P): a refusal is told by its kind only; checkout_start below once the press passed every check
    // here and the order is really sent. A push to a queue: it never waits on anything and never fails the order
    const analyticsStoreId = Number(items[0].storeId);
    const checkoutError = (code: CheckoutErrorCode) => track('checkout_error', { store_id: analyticsStoreId, props: { code } });

    if (isStoreLocked) {
      checkoutError('store_closed');
      hapticFeedback('error');
      void showAlert(t('cartStoreLockedAlert'));
      return;
    }
    if (isNotAccepting) {
      checkoutError('store_closed');
      hapticFeedback('error');
      void showAlert(`${tx('notAccepting')}. ${t('cartSavedTryLater')}`);
      return;
    }
    if (lineProblems.length > 0) {
      checkoutError('item_unavailable');
      hapticFeedback('error');
      void showAlert(t('cartLineProblemsAlert'));
      return;
    }
    if (priceChanges.length > 0) {
      checkoutError('validation');
      hapticFeedback('error');
      void showAlert(t('cartPriceChangedAlert'));
      return;
    }
    if (deliveryMethod === 'delivery' && isQuoteBlocking) {
      // Still being asked for: a wait, not an error
      const quoteError = checkoutErrorCodeOfQuote(quote);
      if (quoteError) checkoutError(quoteError);
      hapticFeedback('error');
      void showAlert(quote.status === 'refused' ? quote.message : quote.status === 'error' ? t('cartQuoteErrorAlert') : t('cartQuoteLoadingAlert'));
      return;
    }
    if (isMinOrderNotMet) {
      checkoutError('min_order');
      void showAlert(t('cartMinOrderAlert', { amount: formatMoney(minOrderLimit) }));
      return;
    }
    // The server refuses an order its store does not take this way or with this payment
    if (deliveryMethod === null) {
      checkoutError('store_closed');
      hapticFeedback('error');
      void showAlert(t('cartNoOrderTypeAlert'));
      return;
    }
    if (effectivePaymentMethod === null) {
      checkoutError('payment');
      hapticFeedback('error');
      void showAlert(t('cartNoPaymentAlert'));
      return;
    }
    if (deliveryMethod === 'delivery' && !selectedAddress) {
      checkoutError('validation');
      void showAlert(t('cartChooseAddressAlert'));
      return;
    }

    // Never send made-up coordinates: they silently pick the wrong branch and delivery fee.
    if (deliveryMethod === 'delivery' && !deliveryPoint) {
      checkoutError('validation');
      hapticFeedback('error');
      void showAlert(t('cartAddressNoPointAlert'));
      return;
    }

    if (deliveryMethod === 'pickup' && !selectedBranch) {
      checkoutError('store_closed');
      void showAlert(t('cartNoBranchAlert'));
      return;
    }

    // Audit au4 F5: the menu's current prices have not arrived: the saved prices of the cart may be old
    if (!isMenuReady) {
      checkoutError('network');
      hapticFeedback('error');
      if (isMenuFailed) refreshMenu();
      void showAlert(isMenuFailed ? t('cartMenuError') : t('cartMenuWaitAlert'));
      return;
    }
    // Audit au4 F1: nothing is ordered on a total the server did not give for this very cart
    if (priced === null) {
      checkoutError(preview.status === 'refused' ? 'validation' : 'network');
      hapticFeedback('error');
      void showAlert(previewRefusal ? previewRefusal.message : preview.status === 'error' ? t('cartPreviewError') : t('cartPreviewWaitAlert'));
      return;
    }

    hapticFeedback('success');
    orderingRef.current = true;
    setIsOrdering(true);
    setAttemptState(null);
    // A version the server no longer takes orders from (the installed app; the Mini App is always the current one)
    if ((await platform.update()) === 'outdated') {
      checkoutError('validation');
      setAttemptState('outdated');
      orderingRef.current = false;
      setIsOrdering(false);
      return;
    }
    track('checkout_start', {
      store_id: analyticsStoreId,
      props: {
        items: cartPieces,
        value: subtotal,
        payment_method: effectivePaymentMethod === 'naqd' ? 'cash' : effectivePaymentMethod,
        order_type: deliveryMethod,
      },
    });

    try {
      const payload = orderPayload();
      if (payload === null) return;

      const result = await sendOrder({
        body: payload,
        post: async (key) => (await api.post<ApiResponse<PlacedOrder>>('/orders', payload, { headers: { 'Idempotency-Key': key } })).data,
        mayStartNew: askForNew,
        onWaiting: () => setAttemptState('checking'),
      });
      switch (result.kind) {
        case 'placed':
          if (showOver(result.order)) return;
          // Changed in another tab while this one was sending: what is there now was not ordered
          showPlaced(result.order, { emptied: JSON.stringify(orderItemsRef.current) === JSON.stringify(payload.items) });
          if (result.order.payment_url) {
            track('payment_redirect', { store_id: analyticsStoreId });
            platform.openPayment(result.order.payment_url);
          }
          return;
        case 'earlier':
          showEarlier(result);
          return;
        case 'waiting':
        case 'unsure':
          hapticFeedback('error');
          setCanLeaveAttempt(mayLeaveAttempt());
          setAttemptState(result.kind);
          return;
        case 'elsewhere':
          void showAlert(checkoutTexts.get('attemptElsewhere'));
          return;
        case 'left':
          return;
        case 'notSent':
          // The server's own refusal has its sentence below; without one, only this is known
          if (!isAxiosError(result.error) || !result.error.response) {
            checkoutError('network');
            hapticFeedback('error');
            setAttemptState('notSent');
            return;
          }
          throw result.error;
        case 'refused':
        case 'failed':
          throw result.error;
      }
    } catch (err) {
      setAttemptState(null);
      logApiError('Failed to place order:', err);
      const response = isAxiosError<ApiErrorBody>(err) ? err.response : undefined;
      const promoErrors = response?.data?.errors?.promo_code;
      checkoutError(response?.status === 422 && promoErrors ? 'validation' : checkoutErrorCode(err));
      if (response?.status === 422 && promoErrors) {
        // The server no longer accepts the promo: drop it and make the user re-check the total.
        const promoMessage = (Array.isArray(promoErrors) ? promoErrors[0] : promoErrors) || response.data?.message || t('cartPromoInvalid');
        setActivePromo(null);
        setPromoError(promoMessage);
        hapticFeedback('error');
        void showAlert(t('cartPromoRemovedAlert', { message: promoMessage }));
      } else if (response?.status === 422 && refusalReasonOf(response.data) === 'total_changed') {
        // The total moved since it was shown (a price, the packaging, the delivery fee): nothing was placed. The menu
        // and the total are asked for again, and the customer confirms the new one
        hapticFeedback('error');
        refreshMenu();
        preview.retry();
        void showAlert(t('cartTotalChangedAlert'));
      } else if (refusalReasonOf(response?.data) === 'deletion_pending') {
        hapticFeedback('error');
        void showAlert(checkoutTexts.get('orderDeletionPending'));
      } else {
        // A sentence the customer can act on ("Tugadi", "bu manzilga yetkazib berilmaydi"), never a raw validation error
        const failure = describeOrderFailure(err);
        hapticFeedback('error');
        if (failure.refreshMenu) refreshMenu();
        if (failure.refreshQuote) quote.retry();
        void showAlert(failure.message);
      }
    } finally {
      orderingRef.current = false;
      setIsOrdering(false);
    }
  };

  const handleClearCart = async () => {
    hapticFeedback('light');
    const confirmed = await showConfirm(t('cartClearText'), {
      title: t('cartClear'),
      confirmText: t('cartClearConfirm'),
      destructive: true,
    });
    if (confirmed) clearCart();
  };

  // Why the order cannot be placed, in the few words a button has; null when nothing is wrong or it is only a matter of
  // waiting. In the order the customer can put things right
  const blockedBy = (): string | null => {
    if (!isOrderDisabled) return null;
    if (isStoreLocked) return t('cartStoreLockedButton');
    if (isNotAccepting) return tx('notAccepting');
    if (lineProblems.length > 0) return t('cartRemoveSoldOutButton');
    if (priceChanges.length > 0) return t('cartConfirmPricesButton');
    if (isQuoteBlocking && quote.status === 'refused') return quote.storeClosed ? tx('notAccepting') : t('cartNoDeliveryButton');
    if (deliveryMethod === null) return tx('notAccepting');
    if (deliveryMethod === 'delivery' && !selectedAddress) return t('cartChooseAddressButton');
    if (deliveryMethod === 'delivery' && !hasDeliveryLocation) return t('cartMarkAddressButton');
    if (isQuoteBlocking && quote.status === 'error') return t('cartQuoteFailedButton');
    if (isMinOrderNotMet && isMinOrderKnown && minOrderLimit > 0) return t('cartMinOrderButton', { amount: formatMoney(minOrderLimit) });
    if (isMenuFailed) return t('cartMenuFailedButton');
    if (preview.status === 'error') return t('cartTotalFailedButton');
    // A promo code that was refused is dropped, and the total asked for again without it
    if (previewRefusal && previewRefusal.promoMessage === null) return t('cartRefusedButton');
    if (preview.status === 'loading' || isQuoteBlocking || !isMenuReady) return null;
    if (effectivePaymentMethod === null) return t(availablePaymentMethods.length === 0 ? 'cartNoPaymentButton' : 'cartKeshbekShortButton');
    return null;
  };

  const blockReason = blockedBy();

  // The checkout action is Telegram's MainButton (or its stand-in in the bottom dock). The variant sheet takes it
  // over while it is open and gives it back when it closes (useMainButton keeps a stack); while an address is being
  // edited the form's own Save/Cancel are the actions, so it steps aside.
  useMainButton({
    // The total is only ever the server's: without it the button names no sum (and cannot be pressed)
    text: blockReason ?? (total === null ? t('cartOrderButtonPlain') : t('cartOrderButton', { total: formatMoney(total) })),
    onClick: handlePlaceOrder,
    enabled: !isOrderDisabled,
    // Every +/- asks for the quote and the total again: the button does not blink grey for it
    waiting: isOrderDisabled && !offline && blockReason === null,
    progress: isOrdering,
    visible: items.length > 0 && !orderSuccess && !showAddressForm,
  });

  if (orderSuccess) {
    return <OrderPlaced orderNumber={successOrderNumber} awaitedPayment={awaitedPayment} />;
  }

  if (items.length === 0) {
    return (
      <div className="flex flex-col gap-4 px-4 pb-4 pt-2 animate-fade-in">
        <PageHeader title={t('cartTitle')} />
        <EmptyState
          icon={ShoppingBag}
          title={t('cartEmptyTitle')}
          text={t('cartEmptyText')}
          action={
            <Link to="/" onClick={() => hapticFeedback('light')} className={buttonClasses()}>
              {t('cartToCatalog')}
            </Link>
          }
        />
      </div>
    );
  }

  // "45-xonadon, 3-qavat": the apartment and floor of a saved address, as the courier will read them
  const addressDetails = (address: Address): string => {
    const apartment = address.apartment?.trim();
    const floor = address.floor?.trim();
    if (apartment && floor) return t('cartAddressDetails', { apartment, floor });
    if (apartment) return t('cartAddressApartment', { apartment });
    return floor ? t('cartAddressFloor', { floor }) : '';
  };

  const radioIndicator = (selected: boolean) => (
    <span
      aria-hidden="true"
      className={cx(
        'flex size-6 shrink-0 items-center justify-center rounded-full border-2',
        selected ? 'border-brand' : 'border-fg-subtle',
      )}
    >
      {selected && <span className="size-3 rounded-full bg-brand" />}
    </span>
  );

  const CHEVRON = 'size-5 shrink-0 text-fg-muted transition-transform';
  const ROW = 'flex min-h-14 w-full cursor-pointer items-center gap-3 px-4 py-2 text-left';

  return (
    <div inert={isOrdering} className="flex flex-col gap-4 px-4 pb-4 pt-2 animate-fade-in">
      <AttemptNotice state={attemptState} onCheck={() => void recover()} onLeave={canLeaveAttempt ? () => void leaveEarlier() : undefined} />
      <PageHeader
        title={t('cartTitle')}
        subtitle={`${storeName ? `${storeName} · ` : ''}${t('cartItemsCount', { n: items.length })}`}
        action={<IconButton icon={Trash2} label={t('cartClear')} variant="danger" onClick={handleClearCart} />}
      />

      {isStoreLocked && (
        <div role="alert" className="flex items-start gap-3 rounded-card bg-danger-soft p-4 text-danger-soft-fg">
          <AlertTriangle aria-hidden="true" className="mt-0.5 size-5 shrink-0" />
          <div>
            <p className="text-body font-bold">{t('cartStoreLockedTitle')}</p>
            <p className="text-footnote">{t('cartSavedTryLater')}</p>
          </div>
        </div>
      )}

      {isNotAccepting && (
        <div role="alert" className="flex items-start gap-3 rounded-card bg-danger-soft p-4 text-danger-soft-fg">
          <AlertTriangle aria-hidden="true" className="mt-0.5 size-5 shrink-0" />
          <div>
            <p className="text-body font-bold">{tx('notAccepting')}</p>
            <p className="text-footnote">{t('cartSavedTryLater')}</p>
          </div>
        </div>
      )}

      {lineProblems.length > 0 && (
        <div role="alert" className="flex items-start gap-3 rounded-card bg-danger-soft p-4 text-danger-soft-fg">
          <AlertTriangle aria-hidden="true" className="mt-0.5 size-5 shrink-0" />
          <div className="flex min-w-0 flex-col items-start gap-2">
            <p className="text-body font-bold">{t('cartLineProblemsTitle')}</p>
            <p className="text-footnote">{t('cartLineProblemsText', { names: lineProblems.map((issue) => titleOf(issue.item)).join(', ') })}</p>
            <Button variant="secondary" onClick={removeUnavailableLines}>
              {t('cartRemoveSoldOut')}
            </Button>
          </div>
        </div>
      )}

      {priceChanges.length > 0 && (
        <div role="alert" className="flex items-start gap-3 rounded-card bg-warning-soft p-4 text-warning-soft-fg">
          <AlertTriangle aria-hidden="true" className="mt-0.5 size-5 shrink-0" />
          <div className="flex min-w-0 flex-col items-start gap-2">
            <p className="text-body font-bold">{t('cartPriceChangedTitle')}</p>
            <p className="text-footnote">{t('cartPriceChangedText', { names: priceChanges.map((issue) => titleOf(issue.item)).join(', ') })}</p>
            <Button variant="secondary" onClick={acceptNewPrices}>
              {t('cartAcceptPrices')}
            </Button>
          </div>
        </div>
      )}

      {/* Delivery or pickup: a way the store switched off stays in sight, but can't be picked. Two halves, or one above the
          other when the largest text of the phone leaves no room for both */}
      <div role="group" aria-label={t('cartOrderTypeLabel')} className="flex flex-wrap gap-1 rounded-card border border-line bg-surface p-1">
        {ORDER_TYPE_TABS.map(({ type, labelKey, icon: Icon }) => {
          const isOffered = availableOrderTypes.includes(type);
          const isActive = deliveryMethod === type;
          return (
            <button
              key={type}
              type="button"
              disabled={!isOffered}
              aria-pressed={isActive}
              onClick={() => {
                selectionChanged();
                setChosenOrderType(type);
              }}
              className={cx(
                'flex min-h-11 flex-[1_1_calc(50%-4px)] flex-col items-center justify-center rounded-control px-2 py-1 transition-colors',
                !isOffered
                  ? 'cursor-not-allowed text-fg-subtle'
                  : isActive
                    ? 'cursor-pointer bg-brand text-on-brand'
                    : 'cursor-pointer text-fg-muted',
              )}
            >
              <span className="flex items-center gap-2 text-body font-bold">
                <Icon aria-hidden="true" className="size-[18px] shrink-0" />
                {t(labelKey)}
              </span>
              {!isOffered && <span className="text-caption">{t(isOutOfArea && type === 'delivery' ? 'cartDeliveryOutOfArea' : 'cartUnavailableNow')}</span>}
            </button>
          );
        })}
      </div>
      {deliveryMethod === null && (
        <div role="alert" className="flex items-start gap-3 rounded-card bg-danger-soft p-4 text-danger-soft-fg">
          <AlertTriangle aria-hidden="true" className="mt-0.5 size-5 shrink-0" />
          <p className="text-footnote">{t('cartNoOrderTypeNote')}</p>
        </div>
      )}

      {/* Where: the delivery address, or the branch to pick up from; nothing while the store takes no order at all */}
      {deliveryMethod === null ? null : deliveryMethod === 'delivery' ? (
        <Section title={t('cartDeliveryAddress')}>
          <Card className="flex flex-col gap-3">
            {showAddressForm ? (
              <div className="flex flex-col gap-3 rounded-card border border-line p-3 animate-fade-in">
                <p className="text-body font-bold text-fg">{editingAddressId !== null ? t('cartEditAddress') : t('cartNewAddress')}</p>
                <AddressLocationField
                  key={editingAddressId ?? 'new'}
                  value={addressDraft}
                  onChange={patchAddressDraft}
                  fallbackCenter={mapFallbackCenter}
                  onClose={closeAddressForm}
                />
                <div className="grid grid-cols-2 gap-3">
                  <input
                    type="text"
                    placeholder={t('cartApartment')}
                    aria-label={t('cartApartment')}
                    maxLength={20}
                    value={addressDraft.apartment}
                    onChange={e => patchAddressDraft({ apartment: e.target.value })}
                    className={fieldClass}
                  />
                  <input
                    type="text"
                    placeholder={t('cartFloor')}
                    aria-label={t('cartFloor')}
                    maxLength={20}
                    value={addressDraft.floor}
                    onChange={e => patchAddressDraft({ floor: e.target.value })}
                    className={fieldClass}
                  />
                </div>
                <div className="flex flex-wrap gap-2">
                  <Button variant="secondary" onClick={closeAddressForm} className="flex-1">
                    {t('cartCancel')}
                  </Button>
                  <Button onClick={handleSaveAddress} disabled={!canSaveAddress} className="flex-1">
                    {t('cartSave')}
                  </Button>
                </div>
                {!canSaveAddress && (
                  <p className="text-center text-footnote text-fg-muted">
                    {t('cartSaveAddressHint')}
                  </p>
                )}
              </div>
            ) : (
              <>
                {addresses.length > 0 && (
                  <div role="radiogroup" aria-label={t('cartAddresses')} className="flex flex-col gap-2">
                    {addresses.map((addr) => {
                      const hasMapPoint = getAddressPoint(addr) !== null;
                      const isSelected = selectedAddressId === addr.id;
                      const details = addressDetails(addr);
                      return (
                        <div
                          key={addr.id}
                          className={cx('flex items-center rounded-card border', isSelected ? 'border-brand bg-brand-soft' : 'border-line bg-surface')}
                        >
                          <button
                            type="button"
                            role="radio"
                            aria-checked={isSelected}
                            onClick={() => {
                              selectionChanged();
                              setSelectedAddressId(addr.id);
                            }}
                            className="flex min-h-14 min-w-0 flex-1 cursor-pointer items-center gap-3 px-3 py-2 text-left"
                          >
                            {radioIndicator(isSelected)}
                            <span className="min-w-0 flex-1">
                              <span className="flex items-center gap-2">
                                <span className="truncate text-body font-bold text-fg">{addr.title}</span>
                                {addr.is_default && (
                                  <span className="shrink-0 rounded-control border border-line bg-surface px-1.5 py-0.5 text-caption font-bold text-fg-muted">{t('cartDefaultAddress')}</span>
                                )}
                              </span>
                              {/* Two lines: the street, which tells one address from another, comes after the city and the district */}
                              <span className="line-clamp-2 text-footnote text-fg-muted"><AddressText>{addr.address}</AddressText></span>
                              {/* Audit au4 F3: the apartment and floor go to the courier with the order */}
                              {details && <span className="block truncate text-caption text-fg-muted" data-testid="address-details">{details}</span>}
                              {!hasMapPoint && (
                                <span className="mt-0.5 flex items-center gap-1 text-caption font-bold text-danger-soft-fg">
                                  <MapPin aria-hidden="true" className="size-3.5" /> {t('cartNotOnMap')}
                                </span>
                              )}
                            </span>
                          </button>
                          <IconButton icon={Pencil} label={t('cartEditAddress')} onClick={() => openEditAddressForm(addr)} className="mr-1" />
                        </div>
                      );
                    })}
                  </div>
                )}
                <Button variant="secondary" fullWidth icon={PlusCircle} onClick={openNewAddressForm}>
                  {t('cartAddAddress')}
                </Button>
                {!selectedAddress && (
                  <p role="status" className="text-footnote text-danger-soft-fg">{t('cartChooseAddressNote')}</p>
                )}
                {selectedAddress && hasDeliveryLocation && (
                  <DeliveryQuoteNote
                    quote={quote}
                    onChoosePickup={
                      availableOrderTypes.includes('pickup')
                        ? () => {
                            selectionChanged();
                            setChosenOrderType('pickup');
                          }
                        : undefined
                    }
                  />
                )}
                {selectedAddress && !hasDeliveryLocation && (
                  <div role="status" className="flex flex-col items-start gap-2 rounded-card bg-warning-soft p-3 text-warning-soft-fg">
                    <p className="text-footnote">{t('cartAddressNoPointNote')}</p>
                    <Button variant="secondary" icon={MapPin} onClick={() => openEditAddressForm(selectedAddress)}>
                      {t('cartMarkOnMap')}
                    </Button>
                  </div>
                )}
              </>
            )}
          </Card>
        </Section>
      ) : (
        <Section title={t('cartPickupPlace')}>
          <Card className="flex flex-col gap-3">
            {isOutOfArea && (
              <div role="status" data-testid="cart-out-of-area-note" className="flex flex-col items-start gap-2 rounded-card bg-warning-soft p-3 text-warning-soft-fg">
                <p className="text-footnote">{t('cartOutOfAreaPickupNote')}</p>
                <Button variant="secondary" icon={MapPin} onClick={() => navigate('/profile')}>
                  {t('outOfAreaChange')}
                </Button>
              </div>
            )}
            {storeBranches.length > 1 && (
              <label className="flex flex-col gap-1.5">
                <span className="text-footnote text-fg-muted">{t('cartChooseBranch')}</span>
                <select
                  value={selectedBranch?.id ?? ""}
                  onChange={(e) => {
                    const id = parseInt(e.target.value);
                    setSelectedBranchId(id);
                    selectionChanged();
                  }}
                  className={fieldClass}
                >
                  {storeBranches.map((branch) => (
                    <option key={branch.id} value={branch.id}>
                      {branch.is_open === false ? `${branch.name} (${t('cartBranchClosedNow')})` : branch.name}
                    </option>
                  ))}
                </select>
              </label>
            )}

            {selectedBranch ? (
              <div className="flex items-start gap-3 rounded-card bg-surface-2 p-3">
                <Store aria-hidden="true" className="mt-0.5 size-5 shrink-0 text-brand" />
                <div className="min-w-0">
                  <p className="text-body font-bold text-fg">{selectedBranch.name || storeName || t('cartYourKitchen')}{selectedBranch.is_open === false && <span className="font-medium text-warning-soft-fg"> · {t('cartBranchClosedNow')}</span>}</p>
                  <p className="text-footnote text-fg-muted"><AddressText>{selectedBranch.address || (storeAddress === DEFAULT_STORE_ADDRESS ? tx('mainBranch') : storeAddress) || t('cartBranchNoAddress')}</AddressText></p>
                  {selectedBranch.phone && (
                    <p className="mt-1 flex items-center gap-1 text-footnote text-fg-muted">
                      <Phone aria-hidden="true" className="size-3.5" /> {selectedBranch.phone}
                    </p>
                  )}
                </div>
              </div>
            ) : (
              <p className="text-footnote text-danger-soft-fg">{t('cartNoBranches')}</p>
            )}
            {selectedBranch && cartStoreId && (
              <PickupTimePicker
                storeId={parseInt(cartStoreId)}
                branchId={selectedBranch.id}
                value={pickupAt}
                onChange={(value, label) => {
                  setPickupAt(value);
                  setPickupLabel(label);
                }}
              />
            )}
          </Card>
        </Section>
      )}

      {/* The items */}
      <Card padded={false}>
        <ul className="divide-y divide-line">
          {items.map((item) => {
            const catalogVariant = findCatalogVariant(item.productId, item.variantId);
            const issue = issueOf(item.id);
            // Shown at the menu's current prices: the ones the order is charged at
            const priced = pricedLineOf(item.id) ?? item;
            // A changed price is a note under the line, not a reason to grey it out
            const lineBlocked = issue !== undefined && issue.problem !== 'price_changed';
            const measured = isMeasuredUnit(item.unit);
            const step = item.quantityStep ?? 0.1;
            const minimum = item.minQuantity ?? step;
            // The stock is the variant's: lines of it with other modifiers count too
            const variantInCart = quantityOfVariant(items, item.variantId);
            const itemStock = getVariantStock(catalogVariant);
            const isAtStockLimit = itemStock !== null && addQuantities(variantInCart, measured ? step : 1) > itemStock;
            return (
              <li key={item.id} className="flex gap-3 p-3">
                <ProductImage src={item.image} className={cx('size-14 rounded-control', lineBlocked && 'opacity-50 grayscale')} />
                <div className="min-w-0 flex-1">
                  <p className="line-clamp-2 text-body font-bold text-fg">{titleOf(item)}</p>
                  {item.combo && item.combo.length > 0 && (
                    <ul aria-label={t('cartComboParts')} className="mt-0.5 text-footnote text-fg-muted">
                      {item.combo.map((part, index) => (
                        <li key={`${part.optionUuid}-${index}`} className="flex justify-between gap-2">
                          <span className="min-w-0">{part.label}</span>
                          {part.priceDelta > 0 && <span className="shrink-0 font-medium text-fg">{`+${formatMoney(part.priceDelta)}`}</span>}
                        </li>
                      ))}
                    </ul>
                  )}
                  {priced.modifiers && priced.modifiers.length > 0 && (
                    <ul aria-label={t('cartChosenModifiers')} className="mt-0.5 text-footnote text-fg-muted">
                      {priced.modifiers.map((modifier) => (
                        <li key={modifier.uuid}>
                          {modifier.name}
                          {modifier.quantity > 1 ? ` × ${modifier.quantity}` : ''}
                          {modifier.priceDelta !== 0 ? ` · +${formatMoney(modifier.priceDelta * modifier.quantity)}` : ''}
                        </li>
                      ))}
                    </ul>
                  )}
                  {issue && (
                    <p role="status" className={cx('mt-1 flex flex-wrap items-center gap-1.5 text-footnote font-bold', lineBlocked ? 'text-danger-soft-fg' : 'text-warning-soft-fg')}>
                      {issue.problem === 'sold_out' && <SoldOutBadge />}
                      {issue.problem === 'sold_out' ? t('cartItemUnavailable') : issue.message}
                    </p>
                  )}
                  <div className="mt-1 flex flex-wrap items-center justify-between gap-x-2 gap-y-1">
                    <div>
                      <p className={cx('text-body font-bold', lineBlocked ? 'text-fg-muted' : 'text-fg')}>{formatMoney(cartLineTotal(priced))}</p>
                      {measured ? (
                        <p className="text-caption text-fg-muted">
                          {formatMoney(priced.price)} / {unitLabel(item.unit)} · {formatQuantity(item.quantity, item.unit)}
                        </p>
                      ) : (
                        item.quantity > 1 && <p className="text-caption text-fg-muted">{formatMoney(priced.price)} × {item.quantity}</p>
                      )}
                    </div>
                    <QuantityStepper
                      quantity={item.quantity}
                      valueLabel={measured ? formatQuantity(item.quantity, item.unit) : undefined}
                      removeAtOne
                      removeAt={measured ? minimum : 1}
                      incrementDimmed={isAtStockLimit || lineBlocked}
                      decrementLabel={item.quantity <= (measured ? minimum : 1) ? t('cartRemoveLine', { name: item.name }) : t('cartDecrease', { name: item.name })}
                      incrementLabel={t('cartIncrease', { name: item.name })}
                      onDecrement={() => {
                        hapticFeedback('medium');
                        const next = subtractQuantities(item.quantity, measured ? step : 1);
                        if (next < (measured ? minimum : 1)) {
                          removeItem(item.id);
                        } else {
                          updateQuantity(item.id, next);
                        }
                      }}
                      onIncrement={() => {
                        if (issue && lineBlocked) {
                          hapticFeedback('error');
                          void showAlert(issue.message);
                          return;
                        }
                        const blocked = getAddBlockedMessage(catalogVariant, variantInCart, measured ? step : 1);
                        if (blocked) {
                          hapticFeedback('error');
                          void showAlert(blocked);
                          return;
                        }
                        hapticFeedback('light');
                        updateQuantity(item.id, addQuantities(item.quantity, measured ? step : 1));
                      }}
                      className="ml-auto"
                    />
                  </div>
                </div>
              </li>
            );
          })}
        </ul>
      </Card>

      {/* Upsell: a few more dishes of the same restaurant */}
      {upsellRecommendations.length > 0 && (
        <Section title={t('cartUpsellTitle')}>
          <div className="scrollbar-hide -mx-4 flex gap-3 overflow-x-auto px-4">
            {upsellRecommendations.map((product) => (
              <div key={product.id} className="flex w-min min-w-36 shrink-0 flex-col gap-2 rounded-card border border-line bg-surface p-2">
                <ProductImage src={product.image_url} className="aspect-square w-full rounded-control" />
                {/* The button's word may make the card wider (the largest text of the phone), the dish's name never does */}
                <div className="w-0 min-w-full flex-1">
                  <h3 className="line-clamp-2 text-footnote font-bold text-fg">{product.name}</h3>
                  <p className="mt-0.5 text-footnote text-fg-muted">{formatMoney(getProductBasePrice(product))}{product.variants?.some((variant) => isMeasuredUnit(variant.unit)) ? ` / ${unitLabel('kg')}` : ''}</p>
                </div>
                <Button variant="secondary" icon={Plus} fullWidth className="px-2! [&>svg]:shrink-0" onClick={() => upsell.start(product)}>
                  {t('cartAdd')}
                </Button>
              </div>
            ))}
          </div>
        </Section>
      )}

      {/* Promo code and the note for the courier: one compact row each */}
      <Card padded={false} className="divide-y divide-line">
        <div>
          {activePromo ? (
            <div className="flex min-h-14 items-center gap-3 px-4 py-2">
              <Ticket aria-hidden="true" className="size-5 shrink-0 text-brand" />
              <div className="min-w-0 flex-1">
                <p className="truncate text-body font-bold text-fg">{t('cartPromoActive', { code: activePromo.code })}</p>
                {activePromo.description && <p className="truncate text-footnote text-fg-muted">{activePromo.description}</p>}
              </div>
              <Button variant="ghost" onClick={removePromoCode}>
                {t('cartCancel')}
              </Button>
            </div>
          ) : (
            <>
              <button type="button" aria-expanded={promoOpen} onClick={() => setPromoOpen((open) => !open)} className={ROW}>
                <Ticket aria-hidden="true" className="size-5 shrink-0 text-brand" />
                <span className="flex-1 text-body font-medium text-fg">{t('cartPromo')}</span>
                <ChevronDown aria-hidden="true" className={cx(CHEVRON, promoOpen && 'rotate-180')} />
              </button>
              {promoOpen && (
                <div className="flex gap-2 px-4 pb-3">
                  <input
                    type="text"
                    value={promoCodeInput}
                    onChange={(e) => setPromoCodeInput(e.target.value.toUpperCase())}
                    placeholder={t('cartPromoPlaceholder')}
                    aria-label={t('cartPromo')}
                    autoComplete="off"
                    autoCapitalize="characters"
                    autoCorrect="off"
                    spellCheck={false}
                    enterKeyHint="done"
                    onKeyDown={(e) => {
                      if (e.key !== 'Enter' || offline) return;
                      e.currentTarget.blur(); // the keyboard goes away: the answer is under it
                      applyPromoCode(promoCodeInput);
                    }}
                    className={`${fieldClass} flex-1`}
                  />
                  <Button onClick={() => applyPromoCode(promoCodeInput)} disabled={offline}>{t('cartApply')}</Button>
                </div>
              )}
            </>
          )}
          {promoError && <p role="alert" className="px-4 pb-3 text-footnote text-danger-soft-fg">{promoError}</p>}
        </div>
        <div>
          <button type="button" aria-expanded={noteOpen} onClick={() => setNoteOpen((open) => !open)} className={ROW}>
            <MessageSquare aria-hidden="true" className="size-5 shrink-0 text-brand" />
            <span className="min-w-0 flex-1">
              <span className="block text-body font-medium text-fg">{deliveryMethod === 'pickup' ? t('cartNote') : t('cartCourierNote')}</span>
              {deliveryNote && !noteOpen && <span className="block truncate text-footnote text-fg-muted">{deliveryNote}</span>}
            </span>
            <ChevronDown aria-hidden="true" className={cx(CHEVRON, noteOpen && 'rotate-180')} />
          </button>
          {noteOpen && (
            <div className="px-4 pb-3">
              <textarea
                rows={2}
                placeholder={t('cartNotePlaceholder')}
                aria-label={t('cartNote')}
                value={deliveryNote}
                onChange={(e) => setDeliveryNote(e.target.value)}
                className={cx(fieldClass, 'resize-none py-2.5')}
              />
            </div>
          )}
        </div>
      </Card>

      {/* Wave P: who sells the food, before the order is placed (consumer law art. 28-1) */}
      {catalog && catalog.storeId === cartStoreId && <SellerInfo seller={catalog.seller} showOperator />}

      {/* Payment method: a vertical list of radios */}
      <Section title={t('paymentMethod')}>
        <Card padded={false}>
          <div role="radiogroup" aria-label={t('paymentMethod')} className="divide-y divide-line">
            {availablePaymentMethods.map((method) => {
              const Icon = PAYMENT_ICONS[method];
              const label = getPaymentMethodLabel(method, t);
              const isDisabled = method === 'keshbek' && !isKeshbekAffordable;
              const isSelected = effectivePaymentMethod === method;
              return (
                <button
                  key={method}
                  type="button"
                  role="radio"
                  aria-checked={isSelected}
                  disabled={isDisabled}
                  onClick={() => {
                    selectionChanged();
                    setChosenPaymentMethod(method);
                  }}
                  className={cx(ROW, 'disabled:cursor-not-allowed disabled:opacity-60')}
                >
                  <Icon aria-hidden="true" className={cx('size-5 shrink-0', isSelected ? 'text-brand' : 'text-fg-muted')} />
                  <span className="min-w-0 flex-1">
                    <span className="block text-body font-medium text-fg">{label}</span>
                    {method === 'keshbek' && balance !== undefined && (
                      <span className="block text-footnote text-fg-muted">
                        {t('cartBalance', { amount: formatMoney(balance) })}{isDisabled ? ` · ${t('cartBalanceShort')}` : ''}
                      </span>
                    )}
                  </span>
                  {radioIndicator(isSelected)}
                </button>
              );
            })}
          </div>
        </Card>
        {effectivePaymentMethod === null && (
          <p role="alert" className="px-1 text-footnote text-danger-soft-fg">
            {availablePaymentMethods.length === 0
              ? t('cartNoPaymentNote')
              : t('cartKeshbekShortNote')}
          </p>
        )}
      </Section>

      {/* Total (the checkout button is the MainButton) */}
      <Card className="flex flex-col gap-3">
        {isMinOrderNotMet && isMinOrderKnown && (
          <div role="alert" className="flex items-start gap-3 rounded-control bg-warning-soft p-3 text-warning-soft-fg">
            <AlertTriangle aria-hidden="true" className="mt-0.5 size-5 shrink-0" />
            <div>
              <p className="text-footnote font-bold">{t('cartMinOrderTitle')}</p>
              <p className="text-footnote">{t('cartMinOrderText', { min: formatMoney(minOrderLimit), now: formatMoney(shownSubtotal) })}</p>
            </div>
          </div>
        )}
        {/* Audit au4 F5: no order on the cart's saved prices: the menu must have loaded */}
        {!isMenuReady && (
          isMenuFailed ? (
            <div role="alert" data-testid="cart-menu-error" className="flex flex-col items-start gap-2 rounded-control bg-danger-soft p-3 text-danger-soft-fg">
              <p className="text-footnote">{t('cartMenuError')}</p>
              <Button variant="secondary" icon={RefreshCw} onClick={refreshMenu}>
                {t('retry')}
              </Button>
            </div>
          ) : (
            <p role="status" className="text-footnote text-fg-muted">{t('cartMenuLoading')}</p>
          )
        )}
        {/* The label takes its words on as many lines as it needs; the amount goes below only when not even its longest word fits beside it */}
        <dl className="flex flex-col gap-2 text-body">
          <div className="flex flex-wrap justify-between gap-x-3">
            <dt className="flex-1 text-fg-muted">{t('cartItemsValue')}</dt>
            <dd className="ml-auto text-right font-bold text-fg">{formatMoney(shownSubtotal)}</dd>
          </div>
          {activePromo && (
            <div className="flex flex-wrap justify-between gap-x-3 text-success-soft-fg" data-testid="checkout-discount">
              <dt className="flex-1">{t('cartPromoDiscount')} ({activePromo.amount}{activePromo.type === 'percentage' ? '%' : ` ${t('cartSum')}`})</dt>
              {/* The server's figure (its cap applied); nothing is shown until it has answered for this cart */}
              <dd className="ml-auto shrink-0 font-bold">{discountAmount !== null ? `- ${formatMoney(discountAmount)}` : preview.status === 'loading' ? t('cartCalculating') : '—'}</dd>
            </div>
          )}
          {/* P6-34: the time the customer picked, in the summary he checks before ordering */}
          {deliveryMethod === 'pickup' && pickupAt && pickupLabel && (
            <div className="flex flex-wrap justify-between gap-x-3" data-testid="checkout-pickup-time">
              <dt className="flex-1 text-fg-muted">{t('pickupAtLabel')}</dt>
              <dd className="ml-auto shrink-0 font-bold text-fg">{pickupLabel}</dd>
            </div>
          )}
          {deliveryMethod === 'delivery' && (
            <div className="flex flex-wrap justify-between gap-x-3">
              <dt className="flex-1 text-fg-muted">{t('cartCourier')}</dt>
              <dd className="ml-auto text-right font-bold text-fg">
                {priced !== null || quote.status === 'ready' || quote.status === 'unconfigured'
                  ? deliveryFee > 0 ? formatMoney(deliveryFee) : t('cartFree')
                  : quote.status === 'loading' ? t('cartCalculating') : '—'}
              </dd>
            </div>
          )}
          {/* Audit au4 F1: the branch's packaging lines (a bag, a bowl per soup), part of what the order is charged */}
          {packagingLines.map((line, index) => (
            <div key={`${line.name}-${index}`} className="flex justify-between gap-3" data-testid="checkout-packaging-line">
              <dt className="max-w-full flex-1 break-words text-fg-muted">
                {t('packagingLabel')}: {line.name}{line.quantity > 1 ? ` × ${line.quantity}` : ''}
              </dt>
              <dd className="ml-auto shrink-0 font-bold text-fg">{formatMoney(toAmount(line.amount))}</dd>
            </div>
          ))}
        </dl>
        <div className="flex flex-wrap items-baseline justify-between gap-x-3 border-t border-line pt-3">
          <span className="text-headline font-bold text-fg">{t('total')}</span>
          <span className="ml-auto text-right text-title font-extrabold text-fg" data-testid="checkout-total">
            {total !== null ? <Money amount={total} /> : preview.status === 'loading' ? t('cartCalculating') : '—'}
          </span>
        </div>
        {/* The total could not be asked for, or the server would refuse this order: no order until it is put right */}
        {preview.status === 'error' && (
          <div role="alert" data-testid="checkout-preview-error" className="flex flex-col items-start gap-2 rounded-control bg-danger-soft p-3 text-danger-soft-fg">
            <p className="text-footnote">{t('cartPreviewError')}</p>
            <Button variant="secondary" icon={RefreshCw} onClick={preview.retry}>
              {t('retry')}
            </Button>
          </div>
        )}
        {previewRefusal && previewRefusal.promoMessage === null && (
          <div role="alert" data-testid="checkout-preview-refused" className="flex flex-col items-start gap-2 rounded-control bg-warning-soft p-3 text-warning-soft-fg">
            <p className="text-footnote">{previewRefusal.message}</p>
            <Button variant="secondary" icon={RefreshCw} onClick={preview.retry}>
              {t('retry')}
            </Button>
          </div>
        )}
      </Card>

      {/* The product sheet of an upsell dish: variant, modifiers, weight */}
      <ProductSheet
        isOpen={!!upsell.sheetProduct}
        onClose={upsell.closeSheet}
        product={upsell.sheetProduct}
        availability={availability}
        onAdd={(choice) => {
          if (upsell.sheetProduct) upsell.addVariant(upsell.sheetProduct, choice.variant, choice);
        }}
      />
    </div>
  );
}
