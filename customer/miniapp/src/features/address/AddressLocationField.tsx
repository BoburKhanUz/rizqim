import { useEffect, useId, useRef, useState, type ReactNode } from 'react';
import { CheckCircle2, MapPin, Search } from 'lucide-react';
import LazyMapPicker from '../../components/map/LazyMapPicker';
import { roundCoordinate } from '../../components/map/geo';
import { useAddressTexts } from '../../i18n/extra/orders';
import { hapticFeedback } from '../../lib/telegram';
import { platform } from '../../platform';
import { useBackLayer, useKeyboard } from '../../platform/hooks';
import { FOCUS } from '../../components/look/classes';
import { Spinner, cx } from '../../components/ui';
import { AddressText } from './AddressText';
import { reverseGeocode, searchAddress } from './geocodeApi';
import { GeolocationError, getCurrentPosition } from './geolocation';
import { namesInAddress } from './placeNames';
import type { PlaceNames } from './placeNames';
import type { GeolocationFailure } from './geolocation';
import type { AddressLocationValue, GeocodedPlace, LatLng } from './types';

const MIN_SEARCH_LENGTH = 3;
// After the last tap/drag, so a few corrections in a row cost one lookup, not several
const REVERSE_DEBOUNCE_MS = 500;

const GEOLOCATION_TEXTS = {
  unsupported: 'locateUnsupported',
  denied: 'locateDenied',
  unavailable: 'locateUnavailable',
  timeout: 'locateTimeout',
} as const satisfies Record<GeolocationFailure, string>;

const nothing = () => {};

// The provider's own fields, with the address text filling what it left out
function placeNames(place: GeocodedPlace): PlaceNames {
  const stated = namesInAddress(place.address);
  return { district: place.district ?? stated.district, region: place.region ?? stated.region };
}

interface Notice {
  tone: 'info' | 'warn';
  text: string;
  /** Said in place of why the location is asked for (installed app). */
  byButton?: boolean;
}

interface AddressLocationFieldProps {
  value: AddressLocationValue;
  /** Gets only what changed. Merge it into the latest state: `setValue((prev) => ({ ...prev, ...patch }))`. */
  onChange: (patch: Partial<AddressLocationValue>) => void;
  /** Where the pin is, by name: null when it has just moved and nothing is known yet. */
  onPlaceNames?: (names: PlaceNames | null) => void;
  /** Where the map opens until a pin exists (the restaurant, say). It only moves the view: it is never saved. */
  fallbackCenter?: LatLng | null;
  /** Marks the address text as required for the surrounding <form>. */
  required?: boolean;
  mapHeight?: number | string;
  /** A screen of its own: the map goes across it, and this stands on a sheet over the map's end. `lead`: beside the search. */
  screen?: { lead?: ReactNode; heading: ReactNode };
  /** Closes the form this is in: in the installed app the system back does it first, before leaving the page. */
  onClose?: () => void;
}

/**
 * The "where do we deliver" part of an address form: find yourself ("Joylashuvim"), look an address up,
 * or drop/drag a pin, all on the map. The pin is the source of truth (the courier and the delivery zone use its coordinates); the
 * address text is what the pin resolves to, via the backend, and can be edited.
 *
 * Coordinates stay null until a real point is picked.
 */
export default function AddressLocationField({ value, onChange, onPlaceNames, fallbackCenter = null, required = false, mapHeight = 300, screen, onClose }: AddressLocationFieldProps) {
  const t = useAddressTexts();
  const inApp = platform.kind === 'app';
  const whyId = useId();
  useBackLayer(onClose !== undefined, onClose ?? nothing);
  const [isLocating, setIsLocating] = useState(false);
  const [isSearching, setIsSearching] = useState(false);
  const [isResolving, setIsResolving] = useState(false);
  const [results, setResults] = useState<GeocodedPlace[] | null>(null);
  // What the pin resolves to, offered (not applied) when the customer has typed an address of their own
  const [suggestion, setSuggestion] = useState<string | null>(null);
  const [notice, setNotice] = useState<Notice | null>(null);

  // The customer's own text must not be overwritten when the pin moves
  const typedRef = useRef(value.address.trim() !== '');
  const reverseAbortRef = useRef<AbortController | null>(null);
  const searchAbortRef = useRef<AbortController | null>(null);
  const inputRef = useRef<HTMLInputElement>(null);
  const keyboard = useKeyboard();
  const reverseTimerRef = useRef<number | null>(null);

  useEffect(() => () => {
    reverseAbortRef.current?.abort();
    searchAbortRef.current?.abort();
    if (reverseTimerRef.current !== null) window.clearTimeout(reverseTimerRef.current);
  }, []);

  const position = value.lat !== null && value.lng !== null ? { lat: value.lat, lng: value.lng } : null;

  const cancelReverse = () => {
    if (reverseTimerRef.current !== null) window.clearTimeout(reverseTimerRef.current);
    reverseTimerRef.current = null;
    reverseAbortRef.current?.abort();
  };

  const resolveAddress = async (point: LatLng) => {
    cancelReverse();
    const controller = new AbortController();
    reverseAbortRef.current = controller;
    setIsResolving(true);

    try {
      const place = await reverseGeocode(point.lat, point.lng, controller.signal);
      if (controller.signal.aborted) return;
      if (!place) {
        setNotice({ tone: 'warn', text: t('noAddressHere') });
      } else if (typedRef.current) {
        // The customer's text stays; where the pin is comes from the pin all the same
        onPlaceNames?.(placeNames(place));
        setSuggestion(place.address);
      } else {
        onPlaceNames?.(placeNames(place));
        onChange({ address: place.address });
      }
    } catch {
      if (controller.signal.aborted) return;
      setNotice({ tone: 'warn', text: t('resolveFailed') });
    } finally {
      if (reverseAbortRef.current === controller) setIsResolving(false);
    }
  };

  // The customer tapped the map or dragged the pin
  const handlePick = (point: LatLng) => {
    setNotice(null);
    setResults(null);
    setSuggestion(null);
    onPlaceNames?.(null);
    onChange({ lat: point.lat, lng: point.lng });

    cancelReverse();
    setIsResolving(true);
    reverseTimerRef.current = window.setTimeout(() => {
      reverseTimerRef.current = null;
      void resolveAddress(point);
    }, REVERSE_DEBOUNCE_MS);
  };

  const handleLocate = async () => {
    hapticFeedback('light');
    setIsLocating(true);
    setNotice(null);
    setResults(null);
    setSuggestion(null);

    try {
      const device = await getCurrentPosition();
      const point = { lat: roundCoordinate(device.lat), lng: roundCoordinate(device.lng) };
      onPlaceNames?.(null);
      onChange({ lat: point.lat, lng: point.lng });
      hapticFeedback('success');
      void resolveAddress(point);
    } catch (err) {
      hapticFeedback('error');
      const reason = err instanceof GeolocationError ? err.reason : 'unavailable';
      setNotice({ tone: 'warn', text: t(inApp && reason === 'denied' ? 'locateDeniedApp' : GEOLOCATION_TEXTS[reason]), byButton: inApp });
    } finally {
      setIsLocating(false);
    }
  };

  // Explicit (button / Enter), not as-you-type: the geocoder's usage policy forbids autocomplete-style traffic
  const handleSearch = async () => {
    const query = value.address.trim();
    if (query.length < MIN_SEARCH_LENGTH || isSearching) return;

    hapticFeedback('light');
    searchAbortRef.current?.abort();
    const controller = new AbortController();
    searchAbortRef.current = controller;
    setIsSearching(true);
    setNotice(null);
    setSuggestion(null);

    try {
      const found = await searchAddress(query, controller.signal);
      if (controller.signal.aborted) return;
      setResults(found);
      if (found.length === 0) {
        setNotice({ tone: 'info', text: t('nothingFound') });
      } else {
        inputRef.current?.blur(); // the keyboard goes away: what was found is under it
      }
    } catch {
      if (controller.signal.aborted) return;
      setResults(null);
      setNotice({ tone: 'warn', text: t('searchFailed') });
    } finally {
      if (searchAbortRef.current === controller) setIsSearching(false);
    }
  };

  const handleSelectResult = (place: GeocodedPlace) => {
    hapticFeedback('light');
    cancelReverse(); // the address of the pin it replaces no longer applies
    setIsResolving(false);
    typedRef.current = false;
    setResults(null);
    setSuggestion(null);
    setNotice(null);
    onPlaceNames?.(placeNames(place));
    onChange({ address: place.address, lat: roundCoordinate(place.lat), lng: roundCoordinate(place.lng) });
  };

  const handleApplySuggestion = () => {
    if (suggestion === null) return;
    hapticFeedback('light');
    typedRef.current = false;
    onChange({ address: suggestion });
    setSuggestion(null);
  };

  const canSearch = value.address.trim().length >= MIN_SEARCH_LENGTH && !isSearching;

  const round = 'flex size-11 shrink-0 cursor-pointer items-center justify-center rounded-full';
  // The keyboard leaves half of the screen: the map gives way to what is being typed
  const typing = screen !== undefined && keyboard.open;
  const height = typing ? 148 : mapHeight;

  return (
    <div className="flex flex-col">
      {/* So little of the map has no room for its buttons under the search */}
      <div className={cx('relative', typing && '[&_.leaflet-control-zoom]:hidden')}>
        <LazyMapPicker position={position} onPick={handlePick} fallbackCenter={fallbackCenter} height={height} underSheet={screen !== undefined} />
        {/* The edges of the screen are the system's back gesture and the page's own scroll: no map to drag there */}
        {screen && ['left-0', 'right-0'].map((side) => <span key={side} aria-hidden="true" data-testid="map-edge" className={cx('absolute inset-y-0 z-10 w-4', side)} />)}

        <div className={cx('pointer-events-none absolute inset-x-0 top-0 z-20 flex flex-col gap-2 [&>*]:pointer-events-auto', screen ? 'p-3.5' : 'p-2.5')}>
          <div className="flex gap-2.5">
            {screen?.lead}
            <div className="flex min-w-0 flex-1 items-center rounded-full bg-surface shadow-float focus-within:ring-2 focus-within:ring-ink">
              <input
                ref={inputRef}
                type="text"
                required={required}
                value={value.address}
                enterKeyHint="search"
                aria-label={t('address')}
                placeholder={t('addressPlaceholder')}
                onChange={(event) => {
                  typedRef.current = event.target.value.trim() !== '';
                  setResults(null);
                  setSuggestion(null);
                  setNotice(null);
                  onChange({ address: event.target.value });
                }}
                onKeyDown={(event) => {
                  if (event.key === 'Enter') {
                    event.preventDefault();
                    void handleSearch();
                  }
                }}
                className="min-h-11 min-w-0 flex-1 bg-transparent pl-4 text-item text-fg outline-none select-text placeholder:text-fg-muted"
              />
              <button type="button" onClick={handleSearch} disabled={!canSearch} aria-label={t('search')} title={t('search')} className={cx(round, FOCUS, 'text-fg disabled:cursor-not-allowed disabled:text-fg-muted')}>
                {isSearching ? <Spinner /> : <Search aria-hidden="true" className="size-5" />}
              </button>
            </div>
          </div>

          {results !== null && results.length > 0 && (
            <ul className="max-h-[min(280px,40svh)] divide-y divide-line overflow-y-auto rounded-button bg-surface shadow-float" aria-label={t('found')}>
              {results.map((place) => (
                <li key={`${place.lat},${place.lng},${place.address}`}>
                  <button
                    type="button"
                    onClick={() => handleSelectResult(place)}
                    className="flex min-h-13 w-full cursor-pointer items-center gap-3 px-4 py-2.5 text-left text-note font-semibold text-fg active:bg-soft"
                  >
                    <MapPin aria-hidden="true" className="size-5 shrink-0 text-fg-muted" />
                    <span className="min-w-0 flex-1"><AddressText>{place.address}</AddressText></span>
                  </button>
                </li>
              ))}
            </ul>
          )}
        </div>

        <button
          type="button"
          onClick={handleLocate}
          disabled={isLocating}
          aria-busy={isLocating || undefined}
          aria-describedby={inApp ? whyId : undefined}
          className={cx(
            'absolute z-10 min-h-[46px] cursor-pointer items-center gap-2 rounded-full bg-surface pr-4 pl-3 text-body font-bold text-fg shadow-float',
            FOCUS,
            typing ? 'hidden' : 'flex',
            // Above the credits of the map
            screen ? 'right-3.5 bottom-14' : 'right-2.5 bottom-7',
          )}
        >
          {isLocating ? <Spinner className="size-5" /> : <MapPin aria-hidden="true" className="size-5 text-action" />}
          {/* The name in full ("Joylashuvimni aniqlash") begins with the word that is seen ("Joylashuvim") */}
          {isLocating ? t('locating') : (
            <>
              <span aria-hidden="true">{t('locateShort')}</span>
              <span className="sr-only">{t('locate')}</span>
            </>
          )}
        </button>
      </div>

      <div className={cx('flex flex-col', screen ? 'relative z-10 -mt-7 rounded-t-panel bg-page px-5 pt-5' : 'pt-2.5')}>
        {screen?.heading}
        {suggestion !== null && (
          <button type="button" onClick={handleApplySuggestion} className={cx('mt-1.5 mb-2 min-h-11 w-full cursor-pointer rounded-button bg-soft px-4 py-2.5 text-left text-note text-fg', FOCUS)}>
            <span className="block font-bold">{t('byMap')}</span>
            {suggestion}
          </button>
        )}
        {/* The phone asks for the permission on the tap of the button: why, before it does. Telegram asks in its own way */}
        {inApp && (
          <div id={whyId} role="status" className="text-note">
            {notice?.byButton ? <p className="font-semibold text-warning-soft-fg">{notice.text}</p> : position === null && <p className="text-fg-muted">{t('locateWhy')}</p>}
          </div>
        )}
        <div role="status" className="flex flex-col gap-0.5 text-note">
          {isResolving && (
            <p className="flex items-center gap-1.5 text-fg-muted">
              <Spinner className="size-3.5" /> {t('resolving')}
            </p>
          )}
          {notice && !notice.byButton && <p className={notice.tone === 'warn' ? 'font-semibold text-warning-soft-fg' : 'text-fg-muted'}>{notice.text}</p>}
          {position ? (
            <p className="flex items-start gap-1.5 text-fg-muted">
              <CheckCircle2 aria-hidden="true" className="mt-px size-[18px] shrink-0 text-success-soft-fg" />
              {t('pinSet')}
            </p>
          ) : (
            <p className="text-warning-soft-fg">{t('pinMissing')}</p>
          )}
        </div>
      </div>
    </div>
  );
}
