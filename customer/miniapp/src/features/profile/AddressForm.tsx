import { useCallback, useId, useState, type FormEvent } from 'react';
import { ActionBar, ShopButton, TextField, shopButtonClasses, softFieldClass } from '../../components/look';
import { useFullScreenPage } from '../../components/navigation/fullScreen';
import { useLeave } from '../../components/navigation/useLeave';
import { Field, PageHeader } from '../../components/ui';
import { showConfirm } from '../../lib/dialogs';
import { hapticFeedback } from '../../lib/telegram';
import { useLanguageStore } from '../../store/languageStore';
import { useAddressStore, type Address } from '../../store/useAddressStore';
import AddressLocationField from '../address/AddressLocationField';
import { toLatLng } from '../address/coordinates';
import { matchPlaces, namesInAddress, type PlaceNames } from '../address/placeNames';
import type { AddressLocationValue } from '../address/types';

interface Region {
  id: number;
  name: string;
  name_ru?: string | null;
  is_active: boolean;
}

interface District extends Region {
  region_id: number;
}

// GET /locations
export interface Locations {
  regions: Region[];
  districts: District[];
}

interface PlaceSelectProps {
  label: string;
  places: Region[];
  value: number | '';
  onChange: (id: number | '') => void;
  required: boolean;
  disabled: boolean;
}

function PlaceSelect({ label, places, value, onChange, required, disabled }: PlaceSelectProps) {
  return (
    <Field label={label} className="[&>label]:text-note [&>label]:font-semibold">
      {(control) => (
        <select
          {...control}
          required={required}
          disabled={disabled || places.length === 1}
          value={value}
          onChange={(event) => onChange(event.target.value ? Number(event.target.value) : '')}
          className={softFieldClass}
        >
          {places.length > 1 && <option value="">{label}</option>}
          {places.map((place) => (
            <option key={place.id} value={place.id}>
              {place.name}
            </option>
          ))}
        </select>
      )}
    </Field>
  );
}

/** A new address, or `address` to change: that is also how one saved without a map point gets one. */
export function AddressForm({ address, locations }: { address?: Address; locations: Locations }) {
  const { t } = useLanguageStore();
  const { addresses, addAddress, updateAddress, deleteAddress } = useAddressStore();
  const leave = useLeave('/profile/addresses');
  const formId = useId();
  useFullScreenPage();

  const [title, setTitle] = useState(address?.title ?? '');
  // Address text and map pin: the pin starts empty and only ever holds a point the customer picked
  const [location, setLocation] = useState<AddressLocationValue>(() => {
    const point = toLatLng(address?.lat, address?.lng);
    return { address: address?.address ?? '', lat: point?.lat ?? null, lng: point?.lng ?? null };
  });
  const patchLocation = useCallback((patch: Partial<AddressLocationValue>) => setLocation((prev) => ({ ...prev, ...patch })), []);
  // Where the pin is, by name. null: it moved and nothing is known yet; undefined: not looked up in this form (a
  // saved address), so only the address text says where it is
  const [placeNames, setPlaceNames] = useState<PlaceNames | null | undefined>(undefined);
  const [apartment, setApartment] = useState(address?.apartment ?? '');
  const [comment, setComment] = useState(address?.comment ?? '');
  const [pickedRegion, setPickedRegion] = useState<number | ''>(address?.region_id ?? '');
  const [pickedDistrict, setPickedDistrict] = useState<number | ''>(address?.district_id ?? '');

  // A pinned address takes its region and district from where the pin is (the geocoder's names, or else what the
  // address text says), matched against the active ones; none matching leaves them empty. Only without a pin does the
  // form pick: a single choice is simply the value.
  const regions = locations.regions.filter((region) => region.is_active);
  const activeDistricts = locations.districts.filter((district) => district.is_active);
  const point = toLatLng(location.lat, location.lng);
  const pinned = point === null
    ? null
    : matchPlaces(placeNames === undefined ? namesInAddress(location.address) : placeNames ?? { district: null, region: null }, regions, activeDistricts);
  const regionId: number | '' = pinned ? pinned.regionId : regions.length === 1 ? regions[0].id : pickedRegion;
  const districts = activeDistricts.filter((district) => district.region_id === Number(regionId));
  const districtId: number | '' = pinned ? pinned.districtId : districts.length === 1 ? districts[0].id : pickedDistrict;

  const save = (event: FormEvent) => {
    event.preventDefault();
    // The pin is what the delivery zone and the courier use: no address is saved without one
    if (!title || !location.address.trim() || !point) return;
    hapticFeedback('medium');
    const fields = {
      title,
      address: location.address.trim(),
      apartment,
      comment,
      lat: point.lat,
      lng: point.lng,
      region_id: regionId || undefined,
      district_id: districtId || undefined,
      region_name: locations.regions.find((region) => region.id === regionId)?.name,
      district_name: locations.districts.find((district) => district.id === districtId)?.name,
    };
    if (address) updateAddress(address.id, fields);
    else addAddress({ id: Date.now(), ...fields, is_default: addresses.length === 0 });
    hapticFeedback('success');
    leave();
  };

  const remove = async (id: number) => {
    hapticFeedback('medium');
    if (!(await showConfirm(t('addressDeleteConfirm'), { destructive: true, careful: true, confirmText: t('addressDeleteAction') }))) return;
    leave();
    deleteAddress(id);
    hapticFeedback('success');
  };

  return (
    <div className="px-5 pb-4 animate-fade-in">
      <PageHeader title={address ? t('addressEditTitle') : t('addressNewTitle')} back />
      <form id={formId} onSubmit={save} className="mt-2 flex flex-col gap-4">
        <TextField label={t('addressTitlePlaceholder')} type="text" required value={title} onChange={(event) => setTitle(event.target.value)} />

        {/* Where exactly: find yourself, look an address up or drop a pin on the map */}
        <AddressLocationField value={location} onChange={patchLocation} onPlaceNames={setPlaceNames} required />

        {(!pinned || regionId !== '') && (
          <PlaceSelect
            label={t('addressRegion')}
            places={regions}
            value={regionId}
            required={!pinned}
            disabled={pinned !== null}
            onChange={(id) => {
              setPickedRegion(id);
              setPickedDistrict('');
            }}
          />
        )}
        {(!pinned || districtId !== '') && (
          <PlaceSelect label={t('addressDistrict')} places={districts} value={districtId} required={!pinned} disabled={pinned !== null || !regionId} onChange={setPickedDistrict} />
        )}

        <TextField label={t('addressApartment')} type="text" value={apartment} onChange={(event) => setApartment(event.target.value)} />
        <TextField label={t('addressCourierNote')} type="text" value={comment} onChange={(event) => setComment(event.target.value)} />
      </form>
      {address && (
        <button type="button" onClick={() => void remove(address.id)} className={shopButtonClasses({ kind: 'link', fullWidth: true, className: 'mt-3 text-danger-soft-fg!' })}>
          {t('addressDelete')}
        </button>
      )}

      <ActionBar>
        {!point && <p className="text-center text-note text-fg-muted">{t('addressPinHint')}</p>}
        <ShopButton kind="main" type="submit" form={formId} fullWidth disabled={!point}>
          {address ? t('addressSaveChanges') : t('addressSave')}
        </ShopButton>
      </ActionBar>
    </div>
  );
}
