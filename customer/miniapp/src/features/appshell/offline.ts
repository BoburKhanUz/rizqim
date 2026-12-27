// Whether the phone has a connection, as the browser reports it.
export const isOffline = (): boolean => typeof navigator !== 'undefined' && navigator.onLine === false;

export function onConnectionChange(listener: () => void): () => void {
  window.addEventListener('online', listener);
  window.addEventListener('offline', listener);
  return () => {
    window.removeEventListener('online', listener);
    window.removeEventListener('offline', listener);
  };
}
