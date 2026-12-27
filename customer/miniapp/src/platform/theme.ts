// The theme state and the CSS colour reader both builds share (lib/twa exports them under these names).
import { create } from 'zustand';
import type { ColorScheme } from './types';

interface ThemeState {
  // The scheme the app shows; null: Telegram gave none, the system setting decides (CSS media query)
  scheme: ColorScheme | null;
  // Bumped whenever the theme changes, so colours read from CSS (MainButton) are read again
  revision: number;
}

export const useThemeStore = create<ThemeState>(() => ({ scheme: null, revision: 0 }));

// '#rrggbb' of a CSS colour expression (e.g. 'var(--rz-page)') as the page currently resolves it, or null.
export function resolveCssColor(expression: string): `#${string}` | null {
  if (typeof document === 'undefined' || !document.body) return null;
  const probe = document.createElement('div');
  probe.style.cssText = `position:absolute;width:0;height:0;visibility:hidden;color:${expression}`;
  document.body.appendChild(probe);
  const value = getComputedStyle(probe).color;
  probe.remove();
  const match = /^rgba?\((\d+),\s*(\d+),\s*(\d+)/.exec(value);
  if (!match) return null;
  const hex = match.slice(1, 4).map((part) => Number(part).toString(16).padStart(2, '0')).join('');
  return `#${hex}`;
}
