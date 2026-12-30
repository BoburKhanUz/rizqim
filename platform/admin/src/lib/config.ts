import { DEFAULT_MAP_CONFIG, type MapConfig } from './map';

// Runtime configuration (server side only). Read when a request arrives, never at build time, so one image serves every
// environment. See .env.example.

// Where the Next server calls the backend (the proxy under app/api/backend). Ends with "/api", no trailing slash.
export function apiBaseUrl(): string {
  return (process.env.API_BASE_URL || 'http://127.0.0.1:8000/api').replace(/\/+$/, '');
}

// `Secure` on the session cookie: on in production unless SESSION_COOKIE_SECURE=false (plain-HTTP trials only).
export function secureCookies(): boolean {
  const flag = process.env.SESSION_COOKIE_SECURE?.trim().toLowerCase();
  if (flag === 'false' || flag === '0') return false;
  if (flag === 'true' || flag === '1') return true;
  return process.env.NODE_ENV === 'production';
}

// Map tiles of Yetkazish → Hudud va tarif. An https address: the page's policy (next.config.ts) lets no other picture in.
export function mapConfig(): MapConfig {
  return {
    tileUrl: process.env.MAP_TILE_URL?.trim() || DEFAULT_MAP_CONFIG.tileUrl,
    attribution: process.env.MAP_ATTRIBUTION?.trim() || DEFAULT_MAP_CONFIG.attribution,
  };
}
