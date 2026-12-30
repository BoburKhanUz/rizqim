import type { MapTiles } from '@rizqim/ui/map';

// Map tiles of the running server (MAP_TILE_URL, MAP_ATTRIBUTION; read at runtime in lib/config.ts). The public OSM tile server
// suits light traffic only; production names a provider RIZQIM has an account with, the same as the partner panel's.
export type MapConfig = MapTiles;

export const DEFAULT_MAP_CONFIG: MapConfig = {
  tileUrl: 'https://tile.openstreetmap.org/{z}/{x}/{y}.png',
  attribution: '&copy; <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener noreferrer">OpenStreetMap</a> contributors',
};
