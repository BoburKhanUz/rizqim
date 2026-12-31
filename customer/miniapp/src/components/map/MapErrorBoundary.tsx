import { Component } from 'react';
import type { ReactNode } from 'react';
import { useAddressTexts } from '../../i18n/extra/orders';
import { platform } from '../../platform';
import { Button } from '../ui';

interface MapErrorBoundaryProps {
  children: ReactNode;
  height: number | string;
  /** Shown instead of the notice of the address form. */
  fallback?: ReactNode;
}

interface MapErrorBoundaryState {
  failed: boolean;
}

// The map is a lazily loaded chunk that can fail on a flaky connection. Without this, that failure would take down the
// whole page (the cart); with it, only the map area is replaced and the rest of the form keeps working.
export default class MapErrorBoundary extends Component<MapErrorBoundaryProps, MapErrorBoundaryState> {
  state: MapErrorBoundaryState = { failed: false };

  static getDerivedStateFromError(): MapErrorBoundaryState {
    return { failed: true };
  }

  render() {
    if (!this.state.failed) return this.props.children;
    if (this.props.fallback !== undefined) return this.props.fallback;

    return <MapFailed height={this.props.height} />;
  }
}

function MapFailed({ height }: { height: number | string }) {
  const t = useAddressTexts();
  return (
    <div className="flex flex-col items-center justify-center gap-2 rounded-card bg-danger-soft px-4 text-center" style={{ height }} role="alert">
      <p className="text-footnote font-bold text-danger-soft-fg">{t('mapFailed')}</p>
      <p className="text-caption text-danger-soft-fg">{t('mapFailedHint')}</p>
      <Button variant="secondary" onClick={() => platform.reload()}>
        {t('mapReload')}
      </Button>
    </div>
  );
}
