import { useLayoutEffect } from 'react';
import { demoTexts } from '../../../../i18n/extra/demo';
import type { PlatformShell } from '../../../types';
import { DEMO_MARK } from './mark';

const BAND_PX = 22;

// Stands in for ../../Gate in the sample build: no sign-in, the app at once, under a band that says what this is. The
// band is a host's own top strip to the layout (index.css, --rz-content-top), so it never covers a heading.
export const Gate: PlatformShell['Gate'] = ({ children }) => {
  const t = demoTexts.use();
  useLayoutEffect(() => {
    document.documentElement.style.setProperty('--rz-tg-content-top', `${BAND_PX}px`);
  }, []);
  return (
    <>
      {children}
      <div
        data-testid="demo-band"
        data-build={DEMO_MARK}
        className="pointer-events-none fixed inset-x-0 z-[60] flex items-center justify-center bg-fg text-caption font-bold text-page"
        style={{ top: 'var(--rz-safe-top)', height: BAND_PX }}
      >
        {t('label')}
      </div>
    </>
  );
};
