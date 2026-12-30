import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { BellRing, Check, MapPin, Store } from 'lucide-react';
import { Link, useNavigate } from 'react-router-dom';
import { Button, EmptyState } from '../../components/ui';
import { rememberPickupBranch } from '../../lib/pickupBranch';
import { hapticFeedback } from '../../lib/telegram';
import { platform } from '../../platform';
import { useOffline } from '../../platform/hooks';
import { useAuthStore } from '../../store/authStore';
import { useLanguageStore } from '../../store/languageStore';
import { useAddressStore } from '../../store/useAddressStore';
import { toLatLng } from './coordinates';
import { areaPoint, cancelAreaDemand, fetchAreaDemand, fetchPickupStores, formatDistanceKm, placeNamesOf, requestAreaDemand, type AreaDemandState } from './outOfAreaApi';

// No store's delivery area covers the selected address: said the same way on every list, never an empty page.
// Wave X7: with a pin, two ways on are offered under the message: the nearest stores to collect an order from, and
// "Restoran ochilsa xabar bering" (asked for the pin rounded to about 100 m, with the region and district as names of
// GET /locations and never as text of the address; the server writes once on Telegram).
export default function OutOfAreaState() {
  const navigate = useNavigate();
  const t = useLanguageStore((state) => state.t);
  const { addresses, selectedAddressId } = useAddressStore();
  const address = addresses.find((entry) => entry.id === selectedAddressId) ?? addresses[0];
  const pin = address ? toLatLng(address.lat, address.lng) : null;

  return (
    <div className="flex flex-col gap-5">
      <EmptyState
        icon={MapPin}
        title={t('outOfAreaTitle')}
        text={t('outOfAreaText')}
        action={
          <Button variant="secondary" onClick={() => navigate('/profile')}>
            {t('outOfAreaChange')}
          </Button>
        }
      />
      {pin && <PickupNearby lat={pin.lat} lng={pin.lng} />}
      {pin && address && <NotifyWhenOpen {...areaPoint(pin.lat, pin.lng)} address={address} />}
    </div>
  );
}

// The nearest stores that take pickup orders. Nothing near, or the list failed: the section is simply not there.
function PickupNearby({ lat, lng }: { lat: number; lng: number }) {
  const t = useLanguageStore((state) => state.t);
  const stores = useQuery({
    queryKey: ['market', 'pickup-near', lat, lng] as const,
    queryFn: () => fetchPickupStores(lat, lng),
    staleTime: 60_000,
    retry: 1,
  });
  if (!stores.data || stores.data.length === 0) return null;

  return (
    <section className="flex flex-col gap-2">
      <h2 className="text-body font-bold text-fg">{t('outOfAreaPickupTitle')}</h2>
      <ul aria-label={t('outOfAreaPickupTitle')} className="flex flex-col gap-2">
        {stores.data.map((store) => (
          <li key={store.id}>
            <Link
              to={`/store/${store.uuid}`}
              onClick={() => {
                hapticFeedback('light');
                // The cart starts the pickup at this branch: the store's nearest one that works now
                if (store.pickupBranchId !== null) rememberPickupBranch(store.id, store.pickupBranchId);
              }}
              className="flex min-h-11 items-center gap-3 rounded-card border border-line bg-surface p-3 text-footnote text-fg focus-visible:outline-2 focus-visible:outline-brand"
            >
              <Store aria-hidden="true" className="size-5 shrink-0 text-brand" />
              <span className="min-w-0 flex-1">
                <span className="font-bold">{store.name}</span>
                {` — ${formatDistanceKm(store.distanceKm)}, ${t('outOfAreaPickupNote')}`}
              </span>
            </Link>
          </li>
        ))}
      </ul>
    </section>
  );
}

// The server's own rule (User::hasTelegram): a sign-in by phone alone leaves none, or a made-up one
const hasTelegram = (id: string | null | undefined): boolean => Boolean(id) && !String(id).startsWith('temp_');

// "Restoran ochilsa xabar bering": one request per pin, shown as sent once made, and the customer can take it back.
// `lat` and `lng` are the rounded point (areaPoint), never the pin itself.
function NotifyWhenOpen({ lat, lng, address }: { lat: number; lng: number; address: Parameters<typeof placeNamesOf>[0] }) {
  const t = useLanguageStore((state) => state.t);
  const client = useQueryClient();
  const { offline } = useOffline();
  const canBeWrittenTo = useAuthStore(({ user }) => platform.kind !== 'app' || hasTelegram(user?.telegram_id));
  const key = ['area-demand', lat, lng] as const;
  const state = useQuery({ queryKey: key, queryFn: () => fetchAreaDemand(lat, lng), staleTime: 60_000, retry: 1 });
  const done = (next: AreaDemandState) => client.setQueryData(key, next);
  const ask = useMutation({ mutationFn: async () => requestAreaDemand(lat, lng, await placeNamesOf(address)), onSuccess: done });
  const cancel = useMutation({ mutationFn: () => cancelAreaDemand(lat, lng), onSuccess: done });

  // Unknown (still loading, failed) or switched off: no button rather than one that cannot work
  if (!state.data || (!state.data.available && !state.data.requested)) return null;
  // The message goes out through Telegram only: a customer of the installed app without it is not promised one
  if (!state.data.requested && !canBeWrittenTo) return null;

  const failed = ask.isError || cancel.isError;
  return (
    <section className="flex flex-col items-center gap-2 rounded-card border border-line bg-surface p-4 text-center">
      {state.data.requested ? (
        <>
          <p className="flex items-center gap-2 text-body font-bold text-fg">
            <Check aria-hidden="true" className="size-5 text-success" />
            {t('outOfAreaNotifySent')}
          </p>
          <p className="max-w-xs text-footnote text-fg-muted">{t('outOfAreaNotifySentText')}</p>
          <Button
            variant="ghost"
            loading={cancel.isPending}
            disabled={offline}
            onClick={() => {
              ask.reset();
              cancel.mutate();
            }}
          >
            {t('outOfAreaNotifyCancel')}
          </Button>
        </>
      ) : (
        <>
          <Button
            icon={BellRing}
            loading={ask.isPending}
            disabled={offline}
            onClick={() => {
              hapticFeedback('medium');
              cancel.reset();
              ask.mutate();
            }}
          >
            {t('outOfAreaNotify')}
          </Button>
          <p className="max-w-xs text-caption text-fg-muted">{t('outOfAreaNotifyHint')}</p>
        </>
      )}
      {failed && (
        <p role="alert" className="text-footnote font-bold text-danger">
          {t(ask.isError ? 'outOfAreaNotifyError' : 'outOfAreaNotifyCancelError')}
        </p>
      )}
    </section>
  );
}
