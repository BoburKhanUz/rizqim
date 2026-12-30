import type { StaffApi } from './client';
import { unwrap } from './errors';
import type { JsonRequest, OkData } from './types';

// GET /owner/settings: the owner's own store.
type SettingsAnswer = OkData<'ownerSettings.index'>;
export type OwnerSettings = Omit<SettingsAnswer, 'payment_settings'> & { payment_settings: OwnerPaymentSettings };
// Its payment_settings: one entry per provider (a bare boolean in legacy data; never a secret, only has_secret_key...),
// the delivery fee and switches, the working hours.
export type OwnerPaymentSettings = Omit<SettingsAnswer['payment_settings'], 'delivery_by'> & {
  // Who carries the orders, only in a store with `self_delivery`; `rizqim` only where the options list it
  delivery_by?: DeliveryBy;
  delivery_by_options?: string[];
};
export type DeliveryBy = 'store' | 'rizqim' | 'none';
export type PaymentProviderSettings = Exclude<NonNullable<OwnerPaymentSettings['cash']>, boolean>;
// POST /owner/settings
type UpdateBody = JsonRequest<'ownerSettings.update'>;
export type OwnerSettingsInput = Omit<UpdateBody, 'payment_settings'> & {
  payment_settings: Omit<UpdateBody['payment_settings'], 'delivery_by'> & { delivery_by?: DeliveryBy | null };
};

export async function fetchOwnerSettings(api: StaffApi): Promise<OwnerSettings | null> {
  const body = unwrap(await api.client.GET('/v1/owner/settings'));
  return body.data ?? null;
}

// POST /owner/settings: 422 on `payment_settings` when a provider that cannot be enabled yet was switched on.
export async function saveOwnerSettings(api: StaffApi, input: OwnerSettingsInput): Promise<void> {
  unwrap(await api.client.POST('/v1/owner/settings', { body: input as UpdateBody }));
}

export type UploadedFile = OkData<'ownerSettings.upload'>;

// POST /owner/settings/upload: stores an image (logo, banner) and answers its path (what the settings save) and url.
export async function uploadSettingsFile(api: StaffApi, file: File | Blob): Promise<UploadedFile> {
  const form = new FormData();
  form.append('file', file);
  const body = unwrap(await api.client.POST('/v1/owner/settings/upload', { body: form as never, bodySerializer: (value: unknown) => value as FormData }));
  return body.data;
}
