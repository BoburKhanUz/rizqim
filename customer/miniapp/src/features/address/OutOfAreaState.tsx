import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Check } from 'lucide-react';
import { Link } from 'react-router-dom';
import { StoreRow } from '../../components/catalog/StoreCard';
import { ShopButton, SoftNotice, shopButtonClasses } from '../../components/look';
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
// "Ochilsa xabar bering" (asked for the pin rounded to about 100 m, with the region and district as names of
// GET /locations and never as text of the address; the server writes once on Telegram).
export default function OutOfAreaState() {
  const t = useLanguageStore((state) => state.t);
  const { addresses, selectedAddressId } = useAddressStore();
  const address = addresses.find((entry) => entry.id === selectedAddressId) ?? addresses[0];
  const pin = address ? toLatLng(address.lat, address.lng) : null;

  return (
    <div className="flex flex-col gap-7.5 pt-2">
      <section className="flex flex-col gap-4.5">
        <h2 className="text-screen font-extrabold text-fg">{t('outOfAreaTitle')}</h2>
        {pin && address ? (
          <NotifyWhenOpen {...areaPoint(pin.lat, pin.lng)} address={address} />
        ) : (
          <ChangeAddress />
        )}
      </section>
      {pin && <PickupNearby lat={pin.lat} lng={pin.lng} />}
    </div>
  );
}

function ChangeAddress() {
  const t = useLanguageStore((state) => state.t);
  return (
    <Link to="/profile" className={shopButtonClasses({ className: 'min-w-0 flex-1 px-1.5! text-body!' })}>
      {t('outOfAreaChange')}
    </Link>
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
    <section>
      <h2 className="text-title font-extrabold text-fg">{t('outOfAreaPickupTitle')}</h2>
      <ul aria-label={t('outOfAreaPickupTitle')} className="mt-1">
        {stores.data.map((store) => (
          <li key={store.id} className="flex py-3">
            <StoreRow
              to={`/store/${store.uuid}`}
              name={store.name}
              imageUrl={null}
              onClick={() => {
                hapticFeedback('light');
                // The cart starts the pickup at this branch: the store's nearest one that works now
                if (store.pickupBranchId !== null) rememberPickupBranch(store.id, store.pickupBranchId);
              }}
            >
              <span>{t('outOfAreaPickupNote')}</span>
              <span className="mt-1.5 font-semibold text-fg">{formatDistanceKm(store.distanceKm)}</span>
            </StoreRow>
          </li>
        ))}
      </ul>
    </section>
  );
}

// The server's own rule (User::hasTelegram): a sign-in by phone alone leaves none, or a made-up one
const hasTelegram = (id: string | null | undefined): boolean => Boolean(id) && !String(id).startsWith('temp_');

// "Ochilsa xabar bering": one request per pin, shown as sent once made, and the customer can take it back.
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

  // Unknown (still loading, failed) or switched off: no button rather than one that cannot work. The message goes out
  // through Telegram only: a customer of the installed app without it is not promised one
  const offered = state.data && (state.data.requested || (state.data.available && canBeWrittenTo));
  if (!state.data || !offered) return <ChangeAddress />;

  const failed = ask.isError || cancel.isError;
  return (
    <>
      <div className="flex gap-2.5">
        <ChangeAddress />
        {!state.data.requested && (
          <ShopButton
            kind="soft"
            loading={ask.isPending}
            disabled={offline}
            onClick={() => {
              hapticFeedback('medium');
              cancel.reset();
              ask.mutate();
            }}
            className="min-w-0 flex-1 px-1.5! text-body!"
          >
            {t('outOfAreaNotify')}
          </ShopButton>
        )}
      </div>
      {state.data.requested ? (
        <SoftNotice
          icon={Check}
          role="status"
          title={t('outOfAreaNotifySent')}
          action={
            <button
              type="button"
              disabled={cancel.isPending || offline}
              aria-busy={cancel.isPending || undefined}
              onClick={() => {
                ask.reset();
                cancel.mutate();
              }}
              className={shopButtonClasses({ kind: 'link', className: '-my-2.5 text-body!' })}
            >
              {t('outOfAreaNotifyCancel')}
            </button>
          }
        >
          {t('outOfAreaNotifySentText')}
        </SoftNotice>
      ) : (
        <p className="-mt-2 text-note text-fg-muted">{t('outOfAreaNotifyHint')}</p>
      )}
      {failed && (
        <p role="alert" className="text-note font-bold text-danger-soft-fg">
          {t(ask.isError ? 'outOfAreaNotifyError' : 'outOfAreaNotifyCancelError')}
        </p>
      )}
    </>
  );
}
