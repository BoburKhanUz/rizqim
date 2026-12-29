import { useEffect } from 'react';
import { useMap } from 'react-leaflet';

// Leaflet only measures its container once: tell it when the layout changes (keyboard, rotation, form growing)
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
