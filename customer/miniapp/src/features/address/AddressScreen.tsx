import { useCallback, useState } from 'react';
import { ArrowLeft } from 'lucide-react';
import { ChoiceTile, RoundButton, TextField } from '../../components/look';
import { useMainButton } from '../../hooks/useMainButton';
import { hapticFeedback } from '../../lib/telegram';
import { isTelegramHost, selectionChanged } from '../../lib/twa';
import { useLanguageStore } from '../../store/languageStore';
import type { Address } from '../../store/useAddressStore';
import AddressLocationField from './AddressLocationField';
import { AddressText } from './AddressText';
import { ADDRESS_KINDS, addressKindOf } from './addressKinds';
import { toLatLng } from './coordinates';
import type { AddressLocationValue, LatLng } from './types';

// What the form gives back: a point is always there
export interface AddressFields {
  title: string;
  address: string;
  lat: number;
  lng: number;
  apartment: string;
  floor: string;
}

interface Draft extends AddressLocationValue {
  title: string;
  apartment: string;
  floor: string;
}

interface AddressScreenProps {
  // The address being changed; null: a new one
  address: Address | null;
  // Its point, when it can be trusted: without one the pin starts empty
  point: LatLng | null;
  // Where the map opens until there is a pin (the restaurant)
  fallbackCenter: LatLng | null;
  onSave: (fields: AddressFields) => void;
  onBack: () => void;
}

// Where to bring the order: the map across the screen with the search on it, and on the sheet what the map does not know
// (what place it is, the flat, the floor). Whoever shows it hides the tabs (lib/subPage.ts).
export function AddressScreen({ address, point, fallbackCenter, onSave, onBack }: AddressScreenProps) {
  const { t } = useLanguageStore();
  const [draft, setDraft] = useState<Draft>(() => ({
    title: address?.title ?? '',
    address: address?.address ?? '',
    lat: point?.lat ?? null,
    lng: point?.lng ?? null,
    apartment: address?.apartment ?? '',
    floor: address?.floor ?? '',
  }));
  const patch = useCallback((changes: Partial<Draft>) => setDraft((prev) => ({ ...prev, ...changes })), []);

  const spot = toLatLng(draft.lat, draft.lng);
  const written = draft.address.trim();
  const kind = addressKindOf(draft.title);

  useMainButton({
    // Off, it says what is missing
    text: spot === null ? t('cartMarkAddressButton') : written === '' ? t('cartWriteAddressButton') : t('cartSaveAddress'),
    enabled: spot !== null && written !== '',
    needsNetwork: false, // the addresses are kept on the phone
    onClick: () => {
      if (spot === null || written === '') return;
      hapticFeedback('medium');
      onSave({
        title: draft.title.trim() || t('cartNewAddress'),
        address: written,
        lat: spot.lat,
        lng: spot.lng,
        apartment: draft.apartment.trim(),
        floor: draft.floor.trim(),
      });
    },
  });

  return (
    <div className="flex flex-col pb-6 animate-fade-in">
      <AddressLocationField
        value={draft}
        onChange={patch}
        fallbackCenter={fallbackCenter}
        onClose={onBack}
        mapHeight="min(420px, 50svh)"
        screen={{
          // Telegram has a back button of its own
          lead: isTelegramHost() ? undefined : <RoundButton icon={ArrowLeft} label={t('back')} tone="photo" onClick={onBack} className="shadow-float" />,
          heading: (
            <h1 className="mb-1.5 line-clamp-3 text-heading font-extrabold break-words text-fg">
              {written ? <AddressText>{written}</AddressText> : t(address ? 'cartEditAddress' : 'cartNewAddress')}
            </h1>
          ),
        }}
      />
      <div className="flex flex-col gap-4 px-5 pt-4">
        <div role="radiogroup" aria-label={t('cartAddressKind')} className="flex gap-2.5">
          {ADDRESS_KINDS.map((option) => (
            <ChoiceTile
              key={option.kind}
              type="radio"
              name="address-kind"
              hideControl
              checked={kind === option.kind}
              onChange={() => {
                selectionChanged();
                patch({ title: t(option.key) });
              }}
              title={t(option.key)}
              className="min-h-[46px] items-center justify-center px-2! py-2!"
            />
          ))}
        </div>
        <div className="grid grid-cols-2 gap-3">
          <TextField label={t('cartApartment')} maxLength={20} value={draft.apartment} onChange={(event) => patch({ apartment: event.target.value })} />
          <TextField label={t('cartFloor')} maxLength={20} value={draft.floor} onChange={(event) => patch({ floor: event.target.value })} />
        </div>
      </div>
    </div>
  );
}
