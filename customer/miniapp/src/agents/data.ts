import { useEffect } from 'react';
import { QueryClient, useInfiniteQuery, useQuery } from '@tanstack/react-query';
import { call, isGone, picture, Refusal, type Pay, type PhotoKind, type Place, type Places, type Today } from './api';
import { adopt, lose, onPlace, useDrafts } from './drafts/store';

// What the server tells, as the screens read it
export const queries = new QueryClient({
  defaultOptions: {
    queries: { staleTime: 15_000, retry: (times, error) => !(error instanceof Refusal && error.status < 500) && times < 1, refetchOnWindowFocus: true, networkMode: 'always' },
    mutations: { networkMode: 'always' },
  },
});

const TODAY = ['today'];
const PLACES = ['places'];
const PAY = ['pay'];
const placeKey = (uuid: string) => ['place', uuid];

export const useToday = () => useQuery({ queryKey: TODAY, queryFn: ({ signal }) => call<Today>('GET', '/today', { signal }) });

/** The pay of a month, null for this one. */
export const usePay = (month: string | null = null) =>
  useQuery({ queryKey: [...PAY, month], queryFn: ({ signal }) => call<Pay>('GET', '/pay', { query: { month }, signal }) });

/** The months to choose from, as last heard: a month that does not load is left for another. */
export const payMonths = (): Pick<Pay, 'months' | 'today'> | undefined =>
  queries.getQueriesData<Pay>({ queryKey: PAY }).find(([, pay]) => pay)?.[1];

export const askPay = () => queries.invalidateQueries({ queryKey: PAY });

export const usePlaces = (step: string | null, q: string) =>
  useInfiniteQuery({
    queryKey: [...PLACES, step, q],
    queryFn: ({ signal, pageParam }) => call<Places>('GET', '/places', { query: { step, q, page: pageParam }, signal }),
    initialPageParam: 1,
    getNextPageParam: (page) => (page.has_more ? page.page + 1 : undefined),
    placeholderData: (before) => before,
  });

/** The place, and its draft on the phone kept up with it. `every`: asked again and again, while something is awaited. */
export function usePlace(uuid: string, every: (place: Place | undefined) => number | false = () => false) {
  const unknown = useDrafts((state) => state.drafts[uuid]?.version === null);
  const query = useQuery({
    queryKey: placeKey(uuid),
    queryFn: ({ signal }) =>
      call<Place>('GET', `/places/${uuid}`, { signal }).catch((error: unknown) => {
        if (isGone(error)) lose(uuid);
        throw error;
      }),
    enabled: !unknown,
    refetchInterval: ({ state }) => every(state.data),
  });
  const { data } = query;
  useEffect(() => {
    if (data) adopt(data);
  }, [data]);
  return query;
}

export const usePicture = (uuid: string, kind: PhotoKind, at: string | null) =>
  useQuery({
    queryKey: ['photo', uuid, kind, at],
    queryFn: async () => URL.createObjectURL(await picture(`/places/${uuid}/photo/${kind}`)),
    enabled: at !== null,
    staleTime: Infinity,
    gcTime: Infinity,
  });

/** A place has changed: its page knows at once, the lists ask again. */
export function told(place: Place): void {
  queries.setQueryData(placeKey(place.uuid), place);
  askLists();
}

function askLists(): void {
  void queries.invalidateQueries({ queryKey: TODAY });
  void queries.invalidateQueries({ queryKey: PLACES });
}
onPlace((uuid, place) => {
  if (place) return told(place);
  void queries.resetQueries({ queryKey: placeKey(uuid) });
  askLists();
});
