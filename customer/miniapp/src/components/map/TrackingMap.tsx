import 'leaflet/dist/leaflet.css';
import './mapPicker.css';
import './trackingMap.css';
import { useEffect, useMemo, useRef } from 'react';
import { createPortal } from 'react-dom';
import { divIcon, type LatLngTuple } from 'leaflet';
import { Bike, House, Store, type LucideIcon } from 'lucide-react';
import { MapContainer, Marker, TileLayer, useMap, useMapEvents, ZoomControl } from 'react-leaflet';
import { openAttributionLink } from './attributionLink';
import { KeepSized } from './KeepSized';
import { AREA_ZOOM, MAP_ATTRIBUTION, MAP_MAX_ZOOM, MAP_TILE_URL } from './mapConfig';
import type { LatLng } from './types';

export interface TrackingMapProps {
  courier: LatLng;
  address: LatLng | null;
  store: LatLng | null;
  /** Height in px. */
  height: number;
  zoomInLabel: string;
  zoomOutLabel: string;
}

const SIZE = { courier: 40, place: 32 };
const pointOf = (place: LatLng): LatLngTuple => [place.lat, place.lng];

// A round mark with one of the app's own icons in it
function Mark({ at, icon: Icon, courier = false }: { at: LatLng; icon: LucideIcon; courier?: boolean }) {
  const size = courier ? SIZE.courier : SIZE.place;
  const [holder, icon] = useMemo(() => {
    const element = document.createElement('span');
    return [element, divIcon({ html: element, className: courier ? 'rz-place rz-place--courier' : 'rz-place', iconSize: [size, size], iconAnchor: [size / 2, size / 2] })] as const;
  }, [courier, size]);
  return (
    <>
      <Marker position={pointOf(at)} icon={icon} interactive={false} keyboard={false} zIndexOffset={courier ? 1000 : 0} />
      {createPortal(<Icon aria-hidden="true" size={size / 2} />, holder)}
    </>
  );
}

// Keeps every mark in view until the customer picks a zoom of their own; then the courier stays in the middle at that zoom.
function Follow({ courier, address, store }: Pick<TrackingMapProps, 'courier' | 'address' | 'store'>) {
  const map = useMap();
  const moving = useRef(false);
  const ownZoom = useRef(false);
  useMapEvents({
    zoomstart() {
      if (!moving.current) ownZoom.current = true;
    },
  });

  const places = [courier, address, store].filter((place) => place !== null).map(pointOf);
  const key = places.join(' ');
  useEffect(() => {
    moving.current = true;
    // Not animated: a map removed while it flies (the courier has just arrived) throws in the next animation frame
    if (ownZoom.current) map.setView(places[0]!, map.getZoom(), { animate: false });
    else map.fitBounds(places, { padding: [32, 32], maxZoom: AREA_ZOOM + 2, animate: false });
    moving.current = false;
    // eslint-disable-next-line react-hooks/exhaustive-deps -- `key` is the places
  }, [map, key]);
  return null;
}

// The courier, the store and the customer's address. Only to look at: one finger scrolls the page, not the map. The words
// beside it (components/OrderTracking.tsx) say the same to a screen reader, so the picture itself is hidden from it.
export default function TrackingMap({ courier, address, store, height, zoomInLabel, zoomOutLabel }: TrackingMapProps) {
  return (
    <div className="rz-map rz-tracking-map relative isolate overflow-hidden rounded-card border border-line bg-surface-2" style={{ height }} onClickCapture={openAttributionLink}>
      <MapContainer
        center={pointOf(courier)}
        zoom={AREA_ZOOM}
        maxZoom={MAP_MAX_ZOOM}
        dragging={false}
        scrollWheelZoom={false}
        keyboard={false}
        zoomControl={false}
        className="h-full w-full"
        ref={(map) => map?.getPane('mapPane')?.setAttribute('aria-hidden', 'true')}
      >
        <TileLayer url={MAP_TILE_URL} attribution={MAP_ATTRIBUTION} maxZoom={MAP_MAX_ZOOM} />
        <ZoomControl zoomInTitle={zoomInLabel} zoomOutTitle={zoomOutLabel} />
        <Follow courier={courier} address={address} store={store} />
        <KeepSized />
        {store && <Mark at={store} icon={Store} />}
        {address && <Mark at={address} icon={House} />}
        <Mark at={courier} icon={Bike} courier />
      </MapContainer>
    </div>
  );
}
