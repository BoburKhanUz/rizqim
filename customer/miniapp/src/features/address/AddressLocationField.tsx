import { useEffect, useId, useRef, useState } from 'react';
import { CheckCircle2, LocateFixed, MapPin, Search } from 'lucide-react';
import LazyMapPicker from '../../components/map/LazyMapPicker';
import { roundCoordinate } from '../../components/map/geo';
import { useAddressTexts } from '../../i18n/extra/orders';
import { hapticFeedback } from '../../lib/telegram';
import { platform } from '../../platform';
import { useBackLayer } from '../../platform/hooks';
import { Button, Spinner, fieldClass } from '../../components/ui';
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
  /** Said under the "find my location" button instead of below the map, which may be off the screen (installed app). */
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
  mapHeight?: number;
  /** Closes the form this is in: in the installed app the system back does it first, before leaving the page. */
  onClose?: () => void;
}

/**
 * The "where do we deliver" part of an address form: find yourself ("Joylashuvimni aniqlash"), look an address up,
 * or drop/drag a pin. The pin is the source of truth (the courier and the delivery zone use its coordinates); the
 * address text is what the pin resolves to, via the backend, and can be edited.
 *
 * Coordinates stay null until a real point is picked.
 */
export default function AddressLocationField({ value, onChange, onPlaceNames, fallbackCenter = null, required = false, mapHeight = 220, onClose }: AddressLocationFieldProps) {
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

  return (
    <div className="flex flex-col gap-3">
      <Button type="button" variant="secondary" fullWidth icon={LocateFixed} loading={isLocating} onClick={handleLocate} aria-describedby={inApp ? whyId : undefined}>
        {isLocating ? t('locating') : t('locate')}
      </Button>
      {/* The phone asks for the permission on that tap: why, before it does. Telegram asks in its own way */}
      {inApp && (
        <div id={whyId} role="status" className="-mt-1 text-footnote">
          {notice?.byButton ? <p className="text-warning-soft-fg">{notice.text}</p> : <p className="text-fg-muted">{t('locateWhy')}</p>}
        </div>
      )}

      <div className="flex gap-2">
        <input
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
          className={`${fieldClass} flex-1 select-text`}
        />
        <button
          type="button"
          onClick={handleSearch}
          disabled={!canSearch}
          aria-label={t('search')}
          title={t('search')}
          className="flex size-11 shrink-0 cursor-pointer items-center justify-center rounded-control bg-brand text-on-brand transition-transform focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand disabled:cursor-not-allowed disabled:opacity-50 motion-safe:active:scale-95"
        >
          {isSearching ? <Spinner /> : <Search aria-hidden="true" className="size-5" />}
        </button>
      </div>

      {results !== null && results.length > 0 && (
        <ul className="divide-y divide-line overflow-hidden rounded-control border border-line bg-surface" aria-label={t('found')}>
          {results.map((place) => (
            <li key={`${place.lat},${place.lng},${place.address}`}>
              <button
                type="button"
                onClick={() => handleSelectResult(place)}
                className="flex min-h-11 w-full cursor-pointer items-start gap-2 px-3 py-2.5 text-left text-footnote text-fg active:bg-brand-soft"
              >
                <MapPin aria-hidden="true" className="mt-0.5 size-4 shrink-0 text-brand" />
                <span className="min-w-0 flex-1"><AddressText>{place.address}</AddressText></span>
              </button>
            </li>
          ))}
        </ul>
      )}

      {suggestion !== null && (
        <button
          type="button"
          onClick={handleApplySuggestion}
          className="min-h-11 w-full cursor-pointer rounded-control bg-brand-soft px-3 py-2.5 text-left text-footnote text-brand-soft-fg"
        >
          <span className="block text-caption font-bold">{t('byMap')}</span>
          {suggestion}
        </button>
      )}

      <LazyMapPicker position={position} onPick={handlePick} fallbackCenter={fallbackCenter} height={mapHeight} />

      <div role="status" className="flex flex-col gap-1">
        {isResolving && (
          <p className="flex items-center gap-1.5 text-footnote text-fg-muted">
            <Spinner className="size-3.5" /> {t('resolving')}
          </p>
        )}
        {notice && !notice.byButton && (
          <p className={notice.tone === 'warn' ? 'text-footnote text-warning-soft-fg' : 'text-footnote text-fg-muted'}>{notice.text}</p>
        )}
        {position ? (
          <p className="flex items-start gap-1.5 text-footnote text-success-soft-fg">
            <CheckCircle2 aria-hidden="true" className="mt-0.5 size-4 shrink-0" />
            {t('pinSet')}
          </p>
        ) : (
          <p className="text-footnote text-warning-soft-fg">
            {t('pinMissing')}
          </p>
        )}
      </div>
    </div>
  );
}
