import { useQuery, type QueryKey } from '@tanstack/react-query';
import { getApiErrorStatus } from '../api/errors';

// Whether the store uses one of the separate apps (the courier app, the partner app). The server names neither flag to its
// clients, so the app's own routes are asked, once for all screens.

export const APP_STALE_MS = 5 * 60_000;
const APP_RETRY_MS = 500;

export interface StoreApp {
  // undefined: not known (still asked, or the answer did not come)
  on: boolean | undefined;
  loading: boolean;
  failed: boolean;
  retry: () => void;
}

export const isForbidden = (error: unknown): boolean => getApiErrorStatus(error) === 403;

interface Question {
  queryKey: QueryKey;
  ask: () => Promise<boolean>;
  // Nothing of the app is this person's: it is off to them, and nobody is asked
  closed: boolean;
  enabled?: boolean;
}

export function useStoreApp({ queryKey, ask, closed, enabled: wanted = true }: Question): StoreApp {
  const enabled = wanted && !closed;
  const query = useQuery({
    queryKey,
    queryFn: ask,
    enabled,
    staleTime: APP_STALE_MS,
    // A refusal stays one: it is not asked again by every screen that opens. Anything else may be a bad moment.
    retry: (failures, error) => !isForbidden(error) && failures < 1,
    retryDelay: APP_RETRY_MS,
    retryOnMount: (one) => !isForbidden(one.state.error),
  });
  return { on: closed ? false : query.data, loading: enabled && query.isPending, failed: query.isError && query.data === undefined, retry: () => void query.refetch() };
}
