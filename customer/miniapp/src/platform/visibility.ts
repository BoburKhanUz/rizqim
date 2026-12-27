// Background and foreground by the page's visibility: what both builds can always tell (Lifecycle, ./types.ts).
function onVisibility(state: DocumentVisibilityState, listener: () => void): () => void {
  if (typeof document === 'undefined') return () => {};
  const handler = () => {
    if (document.visibilityState === state) listener();
  };
  document.addEventListener('visibilitychange', handler);
  return () => document.removeEventListener('visibilitychange', handler);
}

export const onPageHidden = (listener: () => void): (() => void) => onVisibility('hidden', listener);
export const onPageVisible = (listener: () => void): (() => void) => onVisibility('visible', listener);
