import { BriefcaseBusiness, House, MapPin, Pencil, type LucideIcon } from 'lucide-react';
import { cx, PageHeader } from '../ui';
import { RoundButton } from '../look';
import { FOCUS } from '../look/classes';
import { AddressText } from '../../features/address/AddressText';
import { addressKindOf } from '../../features/address/addressKinds';
import { useMainButton } from '../../hooks/useMainButton';
import { selectionChanged } from '../../lib/twa';
import { useLanguageStore } from '../../store/languageStore';
import type { Address } from '../../store/useAddressStore';
import { addressDetails } from './addressDetails';

const ICONS: Record<'home' | 'work' | 'other', LucideIcon> = { home: House, work: BriefcaseBusiness, other: MapPin };

interface AddressStepProps {
  addresses: Address[];
  selectedId: number | null;
  // The spot of an address on the map can be trusted
  isOnMap: (address: Address) => boolean;
  onSelect: (address: Address) => void;
  onEdit: (address: Address) => void;
  onAdd: () => void;
}

// Which of the saved addresses to bring the order to. A step of the cart: a tap chooses and leads back there.
export function AddressStep({ addresses, selectedId, isOnMap, onSelect, onEdit, onAdd }: AddressStepProps) {
  const { t } = useLanguageStore();
  useMainButton({ text: t('cartAddAddress'), onClick: onAdd, needsNetwork: false });
  return (
    <div className="flex flex-col px-5 pb-6 animate-fade-in">
      <PageHeader back title={t('cartDeliveryAddress')} />
      <div role="radiogroup" aria-label={t('cartAddresses')} className="divide-y divide-line">
        {addresses.map((address) => {
          const Icon = ICONS[addressKindOf(address.title) ?? 'other'];
          const taken = selectedId === address.id;
          const details = addressDetails(address, t);
          return (
            <div key={address.id} className="flex items-center gap-1">
              <button
                type="button"
                role="radio"
                aria-checked={taken}
                onClick={() => {
                  selectionChanged();
                  onSelect(address);
                }}
                className={cx('flex min-w-0 flex-1 cursor-pointer items-center gap-3.5 rounded-control py-3 text-left', FOCUS)}
              >
                <span className="flex size-12 shrink-0 items-center justify-center rounded-field bg-soft"><Icon aria-hidden="true" className="size-[22px]" /></span>
                <span className="min-w-0 flex-1">
                  <span className="block text-item font-bold break-words text-fg">
                    {address.title}
                    {address.is_default && <span className="ml-2 text-note font-bold text-success-soft-fg">{t('cartDefaultAddress')}</span>}
                  </span>
                  <span className="line-clamp-3 text-note text-fg-muted"><AddressText>{address.address}</AddressText></span>
                  {/* The apartment and floor go to the courier with the order */}
                  {details && <span className="block text-note text-fg-muted" data-testid="address-details">{details}</span>}
                  {!isOnMap(address) && <span className="block text-note font-bold text-danger-soft-fg">{t('cartNotOnMap')}</span>}
                </span>
                <span aria-hidden="true" className={cx('size-[22px] shrink-0 rounded-full', taken ? 'border-[7px] border-action' : 'border-2 border-fg-muted')} />
              </button>
              <RoundButton icon={Pencil} label={`${t('cartEditAddress')}: ${address.title}`} onClick={() => onEdit(address)} className="-mr-2.5" />
            </div>
          );
        })}
      </div>
    </div>
  );
}
