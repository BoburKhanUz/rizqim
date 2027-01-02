'use client';

import dynamic from 'next/dynamic';
import type { MapConfig } from '@/lib/map';
import { useT } from '../I18nProvider';

const HEIGHT = 220;

// Leaflet touches `window` as soon as it is imported: no server render
const Canvas = dynamic(() => import('../delivery/ZoneMapCanvas'), {
  ssr: false,
  loading: () => <div role="status" aria-busy="true" style={{ height: HEIGHT }} className="animate-pulse rounded-card border border-line bg-surface-2" />,
});

const nothing = () => undefined;

// Where the place is: one point on the shared map
export function PlaceMap({ tiles, name, lat, lng }: { tiles: MapConfig; name: string; lat: number; lng: number }) {
  const t = useT();
  return (
    <div role="group" aria-label={t('agents_mapLabel')}>
      <Canvas key={`${lat},${lng}`} tiles={tiles} height={HEIGHT} branches={[{ id: 1, name, position: [lat, lng] }]} zones={[]} selectedId={null} editor={null} pointTitle={String} dispatch={nothing} onSelectZone={nothing} />
    </div>
  );
}
