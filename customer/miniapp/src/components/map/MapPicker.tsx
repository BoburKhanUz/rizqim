import 'leaflet/dist/leaflet.css';
import './mapPicker.css';
import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import type { RefObject } from 'react';
import type { LatLngTuple, LeafletEvent, LeafletMouseEvent, Marker as LeafletMarker } from 'leaflet';
import { MapContainer, Marker, TileLayer, useMap, useMapEvents, ZoomControl } from 'react-leaflet';
import { cx } from '@rizqim/ui';
import { useAddressTexts } from '../../i18n/extra/orders';
import { platform } from '../../platform';
import { openAttributionLink } from './attributionLink';
import { roundCoordinate } from './geo';
import { KeepSized } from './KeepSized';
import { AREA_ZOOM, CITY_ZOOM, DEFAULT_MAP_CENTER, MAP_ATTRIBUTION, MAP_MAX_ZOOM, MAP_TILE_URL, PIN_ZOOM } from './mapConfig';
import { pinIcon } from './pinIcon';
import type { LatLng } from './types';

export interface MapPickerProps {
  /** The picked point; null until a pin is dropped. */
  position: LatLng | null;
  /** The user tapped the map or dragged the pin. Not called when `position` is changed from outside (search, GPS). */
  onPick: (position: LatLng) => void;
  /** Where the map opens while there is no pin yet (the restaurant, say). Moves the view only, never a value. */
  fallbackCenter?: LatLng | null;
  /** Height in px, or any CSS height. */
  height?: number | string;
  /** Across the whole screen, with a sheet lying over its last 28px: no edge of its own, the credits stand above the sheet. */
  underSheet?: boolean;
}

// Tap anywhere to drop the pin there
function PickOnTap({ onPick }: { onPick: (point: LatLng) => void }) {
  useMapEvents({
    click(event: LeafletMouseEvent) {
      onPick(event.latlng);
    },
  });
  return null;
}

// Brings a pin that was set from outside (GPS, a search result) into view, zoomed in enough to judge it.
// A point the user just picked on this very map is already in view and left alone.
function FollowPosition({ lat, lng, lastPickRef }: { lat: number | null; lng: number | null; lastPickRef: RefObject<LatLng | null> }) {
  const map = useMap();

  useEffect(() => {
    if (lat === null || lng === null) return;
    const picked = lastPickRef.current;
    if (picked && picked.lat === lat && picked.lng === lng) return;
    // Not animated: a map removed while it flies (the form closes right after a result was picked) throws in the next
    // animation frame ("_leaflet_pos" of a removed pane)
    map.setView([lat, lng], Math.max(map.getZoom(), PIN_ZOOM), { animate: false });
  }, [map, lat, lng, lastPickRef]);

  return null;
}

export default function MapPicker({ position, onPick, fallbackCenter = null, height = 220, underSheet = false }: MapPickerProps) {
  const t = useAddressTexts();
  const inApp = platform.kind === 'app';
  // MapContainer reads these once, on mount; FollowPosition moves the view afterwards
  const [initialView] = useState(() => ({
    center: position ?? fallbackCenter ?? DEFAULT_MAP_CENTER,
    zoom: position ? PIN_ZOOM : fallbackCenter ? AREA_ZOOM : CITY_ZOOM,
  }));

  const lastPickRef = useRef<LatLng | null>(null);
  const handlePick = useCallback((point: LatLng) => {
    const picked = { lat: roundCoordinate(point.lat), lng: roundCoordinate(point.lng) };
    lastPickRef.current = picked;
    onPick(picked);
  }, [onPick]);

  const lat = position?.lat ?? null;
  const lng = position?.lng ?? null;
  const markerPosition = useMemo<LatLngTuple | null>(() => (lat !== null && lng !== null ? [lat, lng] : null), [lat, lng]);
  const markerHandlers = useMemo(() => ({
    dragend(event: LeafletEvent) {
      handlePick((event.target as LeafletMarker).getLatLng());
    },
  }), [handlePick]);

  return (
    <div
      className={cx('rz-map rz-picker relative isolate overflow-hidden bg-soft', underSheet ? 'rz-map-sheet' : 'rounded-photo')}
      style={{ height }}
      onClickCapture={openAttributionLink}
    >
      <MapContainer
        center={[initialView.center.lat, initialView.center.lng]}
        zoom={initialView.zoom}
        maxZoom={MAP_MAX_ZOOM}
        scrollWheelZoom={false}
        zoomControl={false}
        className="h-full w-full"
      >
        <TileLayer url={MAP_TILE_URL} attribution={MAP_ATTRIBUTION} maxZoom={MAP_MAX_ZOOM} />
        {/* Below: the search stands at the top. Leaflet's own buttons are named in English */}
        <ZoomControl position="bottomleft" {...(inApp ? { zoomInTitle: t('zoomIn'), zoomOutTitle: t('zoomOut') } : {})} />
        <PickOnTap onPick={handlePick} />
        <FollowPosition lat={lat} lng={lng} lastPickRef={lastPickRef} />
        <KeepSized />
        {markerPosition && <Marker position={markerPosition} icon={pinIcon} draggable eventHandlers={markerHandlers} />}
      </MapContainer>
    </div>
  );
}
