import { lazy, Suspense } from 'react';
import { Bike, House, Store } from 'lucide-react';
import { toLatLng } from '../features/address/coordinates';
import type { TrackingView } from '../hooks/useOrderTracking';
import { orderTrackingTexts } from '../i18n/extra/orderTracking';
import { distanceKm } from '../lib/pickupBranch';
import { useLanguageStore, type Language } from '../store/languageStore';
import type { Order } from '../types';
import MapErrorBoundary from './map/MapErrorBoundary';
import type { LatLng } from './map/types';
import { OrderCourier } from './OrderCourier';

// Leaflet comes only when there is a courier to show
const TrackingMap = lazy(() => import('./map/TrackingMap'));
const MAP_HEIGHT = 220;

type Text = ReturnType<typeof orderTrackingTexts.use>;

const TITLES = {
  waiting: ['waiting', 'waitingHint'],
  delivering: ['delivering', null],
  delivering_other: ['deliveringOther', 'deliveringOtherHint'],
  no_signal: ['noSignal', 'noSignalHint'],
  arrived: ['arrived', null],
  finished: ['finished', null],
  updating: ['updating', null],
  stale: ['stale', 'staleHint'],
} as const satisfies Record<TrackingView['state'], readonly [Parameters<Text>[0], Parameters<Text>[0] | null]>;

// 740 -> "700 metres", 1240 -> "1,2 km": a straight line, so no more digits than it is worth
function distanceText(km: number, t: Text, language: Language): string {
  const hundreds = Math.max(100, Math.round(km * 10) * 100);
  if (hundreds < 1000) return t('metres', { n: hundreds });
  const kilometres = new Intl.NumberFormat(language === 'en' ? 'en-US' : 'ru-RU', { maximumFractionDigits: 1 }).format(hundreds / 1000);
  return t('kilometres', { n: kilometres });
}

function CourierOnMap({ order, courier, store, ageS }: { order: Order; courier: LatLng; store: LatLng | null; ageS: number }) {
  const t = orderTrackingTexts.use();
  const language = useLanguageStore((state) => state.language);
  const address = toLatLng(order.shipping_address?.latitude, order.shipping_address?.longitude);
  const shown = address && store ? 'onMapAll' : address ? 'onMapAddress' : store ? 'onMapStore' : 'onMapCourier';
  const seconds = Math.floor(ageS / 10) * 10;
  return (
    <section aria-label={t('mapLabel')} className="flex flex-col gap-2">
      <p className="sr-only">
        {t(shown)} {address && distanceText(distanceKm(courier, address), t, language)}
      </p>
      <MapErrorBoundary height={MAP_HEIGHT} fallback={<p className="text-note text-fg-muted">{t('mapFailed')}</p>}>
        <Suspense
          fallback={
            <div className="flex items-center justify-center rounded-photo bg-soft text-note text-fg-muted" style={{ height: MAP_HEIGHT }}>
              {t('mapLoading')}
            </div>
          }
        >
          <TrackingMap courier={courier} address={address} store={store} height={MAP_HEIGHT} zoomInLabel={t('zoomIn')} zoomOutLabel={t('zoomOut')} />
        </Suspense>
      </MapErrorBoundary>
      {/* What the marks are; the sentence above says it to a screen reader */}
      <ul aria-hidden="true" className="flex flex-wrap gap-x-4 gap-y-1 px-1 text-footnote text-fg-muted">
        {([[Bike, 'courier', true], [Store, 'store', store !== null], [House, 'address', address !== null]] as const).map(
          ([Icon, label, on]) =>
            on && (
              <li key={label} className="flex items-center gap-1.5">
                <Icon className="size-4 shrink-0 text-fg" />
                {t(label)}
              </li>
            ),
        )}
      </ul>
      <p className="px-1 text-footnote text-fg-muted">{seconds === 0 ? t('ageNow') : t('age', { seconds })}</p>
    </section>
  );
}

// Phase 7 (K3): where the courier of the order is, in words, and on the map while the server lets this customer see them.
// Nothing at all where the store does not follow its couriers (`view` null). With it, the code the customer tells at the door.
export function OrderTracking({ order, view }: { order: Order; view: TrackingView | null }) {
  const t = orderTrackingTexts.use();
  if (!view) return <OrderCourier order={order} />;

  const [title, hint] = TITLES[view.state];
  return (
    <div className="flex flex-col gap-4" data-testid="order-tracking">
      {/* Above the map: it is needed at the door, and the map alone fills a small screen */}
      <OrderCourier order={order} />
      <div className="flex min-w-0 flex-col gap-0.5 px-1">
        {/* Read out when it changes: the state alone, never the minutes or the age that move with every answer */}
        <p role="status" className="text-headline font-bold break-words text-fg">
          {t(title, { name: view.courierName ?? t('courier') })}
        </p>
        {hint && <p className="text-note break-words text-fg-muted">{t(hint)}</p>}
        {view.etaMinutes !== null && (
          <p className="text-note break-words text-fg-muted">
            <span className="font-bold text-fg">{t('eta', { minutes: view.etaMinutes })}</span> <span>{t('etaHint')}</span>
          </p>
        )}
      </div>
      {view.position && <CourierOnMap order={order} courier={view.position} store={view.pickup} ageS={view.positionAgeS ?? 0} />}
    </div>
  );
}
