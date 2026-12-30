'use client';

import 'leaflet/dist/leaflet.css';
import '@rizqim/ui/map.css';
import { ZoneMapCanvas as SharedZoneMap, type ZoneMapProps as SharedProps } from '@rizqim/ui/map';
import { useMapConfig } from '@/lib/apiConfig';
import { useI18n } from '../I18nProvider';

export type { MapBranch, MapZone } from '@rizqim/ui/map';
export type ZoneMapProps = Omit<SharedProps, 'tiles' | 'pointTitle'>;

// The shared zone map (packages/ts/ui/src/map) with this app's tiles and words
export default function ZoneMapCanvas(props: ZoneMapProps) {
  const { t } = useI18n();
  return <SharedZoneMap {...props} tiles={useMapConfig()} pointTitle={(n) => t('zones_vertexTitle', { n })} />;
}
