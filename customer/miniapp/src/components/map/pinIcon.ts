import L from 'leaflet';

// The pin of the picked place, in the colour of the action; its tip is the point. Drawn here: Leaflet's own picture is
// blue, and its path breaks once Vite fingerprints the files.
export const pinIcon = L.divIcon({
  className: 'rz-pin',
  html: '<svg viewBox="0 0 36 46" width="36" height="46" aria-hidden="true"><path d="M18 45C10 33 2 26.5 2 17.5a16 16 0 0 1 32 0C34 26.5 26 33 18 45Z" fill="currentColor" stroke="#fff" stroke-width="2.5"/><circle cx="18" cy="17.5" r="6" fill="none" stroke="#fff" stroke-width="3.5"/></svg>',
  iconSize: [36, 46],
  iconAnchor: [18, 45],
});
