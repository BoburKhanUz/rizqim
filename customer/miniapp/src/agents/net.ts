import { create } from 'zustand';

interface Net {
  /** false: the phone says so, or the last request got no answer. */
  online: boolean;
  answered(): void;
  failed(): void;
}

// The phone often says "online" where nothing gets through: what really happened to the last request counts too
export const useNet = create<Net>((set, get) => ({
  online: typeof navigator === 'undefined' || navigator.onLine !== false,
  answered: () => {
    if (!get().online) set({ online: true });
  },
  failed: () => {
    if (get().online) set({ online: false });
  },
}));

/** How often a silent connection is tried again. */
const TRY_MS = 8_000;

/** Watches the connection for the whole app; `tryOut` asks the server for anything. */
export function watchNet(tryOut: () => void): () => void {
  const back = () => tryOut();
  const gone = () => useNet.getState().failed();
  window.addEventListener('online', back);
  window.addEventListener('offline', gone);
  const timer = setInterval(() => {
    if (!useNet.getState().online && navigator.onLine !== false && !document.hidden) tryOut();
  }, TRY_MS);
  return () => {
    window.removeEventListener('online', back);
    window.removeEventListener('offline', gone);
    clearInterval(timer);
  };
}
