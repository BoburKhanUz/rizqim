'use client';

import 'leaflet/dist/leaflet.css';
import '../management/zoneMap.css';
import { CircleMarker, MapContainer, TileLayer, Tooltip, ZoomControl } from 'react-leaflet';
import { dispatchText } from '@rizqim/staff';
import { useMapConfig } from '@/lib/apiConfig';
import { useI18n } from '../I18nProvider';
import { FitView, KeepSized } from '../management/mapParts';

export interface CourierPlace {
  id: number;
  name: string;
  lat: number;
  lng: number;
}

// Where the couriers are now, by name. The view is fitted when somebody comes or goes, not at every step they make: whoever
// looks at one street is not pulled away from it. A picture only: the cards beside it say who can be reached.
export default function CouriersMapCanvas({ couriers }: { couriers: CourierPlace[] }) {
  const { language } = useI18n();
  const tiles = useMapConfig();
  const lats = couriers.map((one) => one.lat);
  const lngs = couriers.map((one) => one.lng);
  return (
    <div className="rz-zone-map relative isolate h-[320px] overflow-hidden rounded-card border border-line bg-surface-2">
      <MapContainer
        center={[lats[0]!, lngs[0]!]}
        zoom={14}
        maxZoom={19}
        scrollWheelZoom={false}
        keyboard={false}
        zoomControl={false}
        className="h-full w-full"
        ref={(map) => void map?.getPane('mapPane')?.setAttribute('aria-hidden', 'true')}
      >
        <TileLayer url={tiles.tileUrl} attribution={tiles.attribution} maxZoom={19} />
        <ZoomControl zoomInTitle={dispatchText('mapZoomIn', language)} zoomOutTitle={dispatchText('mapZoomOut', language)} />
        <FitView
          bounds={[
            [Math.min(...lats), Math.min(...lngs)],
            [Math.max(...lats), Math.max(...lngs)],
          ]}
          fitKey={couriers.map((one) => one.id).sort((a, b) => a - b).join()}
        />
        <KeepSized />
        {couriers.map((one) => (
          <CircleMarker key={one.id} center={[one.lat, one.lng]} radius={9} className="rz-courier" interactive={false}>
            <Tooltip permanent direction="top" offset={[0, -8]}>
              {one.name}
            </Tooltip>
          </CircleMarker>
        ))}
      </MapContainer>
    </div>
  );
}
