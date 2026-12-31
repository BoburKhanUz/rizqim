import { useEffect, useState } from 'react';
import { MapPin, Pencil } from 'lucide-react';
import { Link, Navigate, useNavigate } from 'react-router-dom';
import { FOCUS } from '../../components/look/classes';
import { cx, EmptyState, PageHeader } from '../../components/ui';
import { useMainButton } from '../../hooks/useMainButton';
import { profileTexts } from '../../i18n/extra/profile';
import { logApiError } from '../../lib/apiError';
import { hapticFeedback } from '../../lib/telegram';
import { selectionChanged } from '../../lib/twa';
import api from '../../services/api';
import { useLanguageStore } from '../../store/languageStore';
import { useAddressStore } from '../../store/useAddressStore';
import type { ApiResponse } from '../../types';
import { addressCardText } from '../address/placeNames';
import { AddressIcon } from '../address/AddressIcon';
import { AddressText } from '../address/AddressText';
import { toLatLng } from '../address/coordinates';
import { AddressForm, type Locations } from './AddressForm';

const NO_LOCATIONS: Locations = { regions: [], districts: [] };

/** The saved addresses (/profile/addresses), and the form of one of them (…/new, …/<id>). */
export function AddressesPage({ item }: { item?: string }) {
  const [locations, setLocations] = useState(NO_LOCATIONS);
  const addresses = useAddressStore((state) => state.addresses);
  useEffect(() => {
    api
      .get<ApiResponse<Partial<Locations>>>('/locations')
      .then(({ data }) => {
        if (data?.success) setLocations({ ...NO_LOCATIONS, ...data.data });
      })
      .catch((err: unknown) => logApiError('Failed to load locations:', err));
  }, []);

  if (!item) return <AddressList />;
  if (item === 'new') return <AddressForm key="new" locations={locations} />;
  const address = addresses.find(({ id }) => String(id) === item);
  return address ? <AddressForm key={address.id} address={address} locations={locations} /> : <Navigate to="/profile/addresses" replace />;
}

function AddressList() {
  const { t } = useLanguageStore();
  const tx = profileTexts.use();
  const navigate = useNavigate();
  const { addresses, selectedAddressId, setSelectedAddressId } = useAddressStore();
  useMainButton({
    text: tx('addAddress'),
    needsNetwork: false, // the addresses are kept on the phone
    onClick: () => {
      hapticFeedback('light');
      navigate('/profile/addresses/new');
    },
  });

  return (
    <div className="px-5 pb-4 animate-fade-in">
      <PageHeader title={tx('addresses')} back />
      {addresses.length === 0 ? (
        <EmptyState icon={MapPin} title={t('addressNone')} />
      ) : (
        <ul className="flex flex-col divide-y divide-line">
          {addresses.map((address) => {
            const chosen = address.id === selectedAddressId;
            return (
              <li key={address.id} className="flex items-center gap-1 py-1.5">
                {/* The next order goes to the chosen one */}
                <button
                  type="button"
                  aria-pressed={chosen}
                  onClick={() => {
                    selectionChanged();
                    setSelectedAddressId(address.id);
                  }}
                  className={cx('flex min-h-20 min-w-0 flex-1 cursor-pointer items-center gap-3.5 rounded-control py-1.5 text-left', FOCUS)}
                >
                  <span aria-hidden="true" className="flex size-12 shrink-0 items-center justify-center rounded-field bg-soft">
                    <AddressIcon title={address.title} className="size-[22px]" />
                  </span>
                  <span className="min-w-0">
                    <span className="flex flex-wrap items-center gap-x-2">
                      <span className="min-w-0 text-[17px]/6 font-bold break-words">{address.title}</span>{' '}
                      {chosen && <span aria-hidden="true" className="text-footnote font-bold text-success-soft-fg">{tx('chosen')}</span>}
                    </span>{' '}
                    <span className="block text-note break-words text-fg-muted">
                      <AddressText>{addressCardText(address)}</AddressText>
                    </span>{' '}
                    {toLatLng(address.lat, address.lng) === null && <span className="mt-1 block text-note font-medium text-danger-soft-fg">{t('addressNoPin')}</span>}
                  </span>
                </button>
                <Link
                  to={`/profile/addresses/${address.id}`}
                  aria-label={`${t('addressEdit')}: ${address.title}`}
                  title={t('addressEdit')}
                  onClick={() => hapticFeedback('light')}
                  className={cx('flex size-11 shrink-0 items-center justify-center rounded-full text-fg-muted', FOCUS)}
                >
                  <Pencil aria-hidden="true" className="size-5" />
                </Link>
              </li>
            );
          })}
        </ul>
      )}
    </div>
  );
}
