import { useEffect } from 'react';
import type { LatLngBoundsExpression } from 'leaflet';
import { useMap } from 'react-leaflet';

// Fits the view to `bounds` whenever `fitKey` changes (another zone picked, the zones just loaded), not on every edit
export function FitView({ bounds, fitKey }: { bounds: LatLngBoundsExpression | null; fitKey: string }) {
  const map = useMap();
  useEffect(() => {
    // Not animated: a map removed mid-flight (the page changes) throws in the next frame
    if (bounds) map.fitBounds(bounds, { padding: [32, 32], maxZoom: 16, animate: false });
    // eslint-disable-next-line react-hooks/exhaustive-deps -- refit on a new key only, not when an edit moves the bounds
  }, [map, fitKey]);
  return null;
}

// Leaflet measures its container once: tell it when the layout changes
export function KeepSized() {
  const map = useMap();
  useEffect(() => {
    if (typeof ResizeObserver === 'undefined') return;
    const observer = new ResizeObserver(() => map.invalidateSize());
    observer.observe(map.getContainer());
    return () => observer.disconnect();
  }, [map]);
  return null;
}
