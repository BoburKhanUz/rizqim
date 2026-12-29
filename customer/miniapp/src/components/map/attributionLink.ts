import type { MouseEvent as ReactMouseEvent } from 'react';
import { platform } from '../../platform';

// A plain link would navigate the Mini App's own WebView away from the app. Only the attribution has links that go
// anywhere: every other <a> in the map is Leaflet's own (the zoom +/- buttons are <a href="#">) and must be left alone.
export function openAttributionLink(event: ReactMouseEvent<HTMLDivElement>) {
  if (!(event.target instanceof Element)) return;
  const link = event.target.closest('a');
  if (!link || !link.closest('.leaflet-control-attribution')) return;
  event.preventDefault();
  platform.openExternal(link.href);
}
