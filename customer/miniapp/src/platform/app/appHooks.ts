import { useCallback, useEffect, useRef, useState, useSyncExternalStore } from 'react';
import { openBackLayer } from '../../features/appshell/back';
import { createKeyboardWatch } from '../../features/appshell/keyboard';
import { isOffline, onConnectionChange } from '../../features/appshell/offline';
import { addPuller, type Puller } from '../../features/appshell/pull';
import { createResumeWatch } from '../../features/appshell/resume';
import { queryClient } from '../../lib/queryClient';
import type { AppHooks } from '../types';
import { device } from './index';
import { native } from './native';

// The shared app hooks in the installed app (C1-W3): React's side of src/features/appshell, which does the work.
const keyboard = createKeyboardWatch(() => native().keyboard(), (listener) => native().onKeyboard(listener));
const resume = createResumeWatch(device.lifecycle());

// The last value a listener outside React should see
function useLatest<T>(value: T) {
  const ref = useRef(value);
  useEffect(() => {
    ref.current = value;
  });
  return ref;
}

const usePullToRefresh: AppHooks['usePullToRefresh'] = (refresh, { enabled = true } = {}) => {
  const [refreshing, setRefreshing] = useState(false);
  const latest = useLatest({ refresh, enabled });
  useEffect(() => {
    const puller: Puller = {
      refresh: () => latest.current.refresh(),
      get enabled() {
        return latest.current.enabled;
      },
      onRefreshing: setRefreshing,
    };
    return addPuller(puller);
  }, [latest]);
  // The indicator is the shell's, one for the whole app (features/appshell/AppFrame.tsx): a page has none to place
  return { refreshing, indicator: null };
};

const useBackLayer: AppHooks['useBackLayer'] = (open, close) => {
  const latest = useLatest(close);
  const closeLayer = useCallback(() => latest.current(), [latest]);
  useEffect(() => (open ? openBackLayer(closeLayer) : undefined), [open, closeLayer]);
};

const useResumeRefresh: AppHooks['useResumeRefresh'] = (keys, afterMs = 0) => {
  const latest = useLatest({ keys, afterMs });
  useEffect(
    () =>
      resume.subscribe(
        () => {
          // What is on the screen is read now, the rest when it is opened. A read that is already on its way (the
          // polled lists start one by themselves) is not sent twice
          for (const queryKey of latest.current.keys) void queryClient.invalidateQueries({ queryKey }, { cancelRefetch: false });
        },
        () => latest.current.afterMs,
      ),
    [latest],
  );
};

export const appHooks: AppHooks = {
  usePullToRefresh,
  useKeyboard: () => useSyncExternalStore(keyboard.subscribe, keyboard.get),
  useOffline: () => ({ offline: useSyncExternalStore(onConnectionChange, isOffline) }),
  useBackLayer,
  useResumeRefresh,
};
