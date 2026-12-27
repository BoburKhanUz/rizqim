import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { BellRing, Check, MapPin, Store } from 'lucide-react';
import { Link, useNavigate } from 'react-router-dom';
import { Button, EmptyState } from '../../components/ui';
import { rememberPickupBranch } from '../../lib/pickupBranch';
import { hapticFeedback } from '../../lib/telegram';
import { useLanguageStore } from '../../store/languageStore';
import { useAddressStore } from '../../store/useAddressStore';
import { toLatLng } from './coordinates';
import { cancelAreaDemand, fetchAreaDemand, fetchPickupStores, formatDistanceKm, requestAreaDemand, type AreaDemandState, type PlaceNames } from './outOfAreaApi';
import { namesInAddress } from './placeNames';

// No store's delivery area covers the selected address: said the same way on every list, never an empty page.
// Wave X7: with a pin, two ways on are offered under the message: the nearest stores to collect an order from, and
// "Do'kon ochilsa xabar bering" (the server keeps the pin rounded to about 100 m and writes once on Telegram).
export default function OutOfAreaState() {
  const navigate = useNavigate();
  const t = useLanguageStore((state) => state.t);
  const { addresses, selectedAddressId } = useAddressStore();
  const address = addresses.find((entry) => entry.id === selectedAddressId) ?? addresses[0];
  const pin = address ? toLatLng(address.lat, address.lng) : null;
  // The names the address was tagged with, else the ones its text states ("..., Andijon tumani, Andijon viloyati")
  const stated = address ? namesInAddress(address.address) : { region: null, district: null };
  const names: PlaceNames = {
    region: address?.region_name ?? stated.region,
    district: address?.district_name ?? stated.district,
  };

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
      {pin && <NotifyWhenOpen lat={pin.lat} lng={pin.lng} names={names} />}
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

// "Do'kon ochilsa xabar bering": one request per pin, shown as sent once made, and the customer can take it back.
function NotifyWhenOpen({ lat, lng, names }: { lat: number; lng: number; names: PlaceNames }) {
  const t = useLanguageStore((state) => state.t);
  const client = useQueryClient();
  const key = ['area-demand', lat, lng] as const;
  const state = useQuery({ queryKey: key, queryFn: () => fetchAreaDemand(lat, lng), staleTime: 60_000, retry: 1 });
  const done = (next: AreaDemandState) => client.setQueryData(key, next);
  const ask = useMutation({ mutationFn: () => requestAreaDemand(lat, lng, names), onSuccess: done });
  const cancel = useMutation({ mutationFn: () => cancelAreaDemand(lat, lng), onSuccess: done });

  // Unknown (still loading, failed) or switched off: no button rather than one that cannot work
  if (!state.data || (!state.data.available && !state.data.requested)) return null;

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
