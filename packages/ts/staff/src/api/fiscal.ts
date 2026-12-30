import type { StaffApi } from './client';
import { StaffApiError, unwrap } from './errors';
import { IDEMPOTENCY_HEADER } from './idempotency';
import type { Product } from '../types';
import type { ProductFiscalInput } from './menu';
import type { JsonRequest, OkData } from './types';

// Fiscal receipts and the fiscal setup (P3-11, P3-14; docs/API.md "Fiskal cheklar", "Onlayn to'lov fiskal cheki"). The
// server decides what a receipt holds, whether a product may be sold and what a problem code means for the payment; these
// functions only call the endpoints.

// --- Codes -----------------------------------------------------------------------------------------------------------------

// MXIK: 17 digits (tasnif.soliq.uz). Package code: digits only, up to 20. The server checks both again.
export const MXIK_PATTERN = /^\d{17}$/;
export const PACKAGE_CODE_PATTERN = /^\d{1,20}$/;
export const isMxik = (value: string): boolean => MXIK_PATTERN.test(value);
export const isPackageCode = (value: string): boolean => PACKAGE_CODE_PATTERN.test(value);

// The services a receipt carries that are not on the menu (stores.fiscal_settings.charges)
export const FISCAL_CHARGES = ['room_fee', 'place_fee', 'min_spend_topup', 'service_charge', 'deposit', 'booking_fee', 'credit', 'delivery', 'packaging'] as const;
export type FiscalChargeKey = (typeof FISCAL_CHARGES)[number];

export const TAX_REGIMES = ['vat', 'vat_simplified', 'turnover'] as const;
export type TaxRegime = (typeof TAX_REGIMES)[number];

// The drivers the receipts can go through. Neither is a real tax-office connection yet (the real one is P3-32).
export const FISCAL_DRIVERS = ['sandbox', 'null'] as const;
export type FiscalDriver = (typeof FISCAL_DRIVERS)[number];

export const FISCAL_RECEIPT_STATUSES = ['pending', 'issued', 'failed'] as const;
// `withdrawn`: the sale was given back whole and its receipt is never sent. A server without the ways out of a refused receipt
// (readWaysOut() null) refuses it as a filter
export const FISCAL_RECEIPT_STATUSES_WITH_WITHDRAWN = [...FISCAL_RECEIPT_STATUSES, 'withdrawn'] as const;
export const FISCAL_RECEIPT_TYPES = ['sale', 'refund', 'advance', 'credit'] as const;
export const FISCAL_PAYMENT_FORMS = ['cash', 'card', 'qr', 'mixed'] as const;

// `fiscal.status` of an online payment (GET /owner/payments) and the problems the owner has to fix (docs/API.md P3-14)
export const ONLINE_FISCAL_STATUSES = ['blocked', 'pending', 'failed', 'recorded'] as const;
export type OnlineFiscalStatus = (typeof ONLINE_FISCAL_STATUSES)[number];
export const ONLINE_FISCAL_PROBLEMS = [
  'mxik_missing',
  'package_code_missing',
  'store_tin_missing',
  'charge_mxik_missing',
  'delivery_mxik_missing',
  'items_missing',
  'sum_mismatch',
  'fiscal_unavailable',
  'payme_platform_cashbox',
  'payme_ofd_rejected',
  'click_credentials_missing',
  'click_submit_failed',
  'click_qr_missing',
] as const;
export type OnlineFiscalProblem = (typeof ONLINE_FISCAL_PROBLEMS)[number];
export const isOnlineFiscalProblem = (code: string): code is OnlineFiscalProblem => (ONLINE_FISCAL_PROBLEMS as readonly string[]).includes(code);

// --- Readiness ("Fiskal tayyorlik") ------------------------------------------------------------------------------------------

// GET /owner/fiscal/readiness (menu.view or settings.manage): the products without a valid MXIK, the charges without a
// code, whether the TIN is set.
export type FiscalReadiness = OkData<'fiscalSettings.readiness'>;
export type ProductMissingMxik = FiscalReadiness['products_missing_mxik'][number];

export async function fetchFiscalReadiness(api: StaffApi): Promise<FiscalReadiness> {
  return unwrap(await api.client.GET('/v1/owner/fiscal/readiness')).data;
}

// GET /owner/fiscal/ofd-marketplace (wave F; menu.view or settings.manage; read only): how ready this store is for
// RIZQIM's own OFD receipts of online marketplace orders. `available` false (and `card` null) while the platform's master
// switch is off: nothing is shown then. The store switch and the komitent confirmation belong to the RIZQIM team.
export type OfdMarketplaceCardAnswer = OkData<'ofdMarketplaceCard.show'>;
export type OfdMarketplaceCard = NonNullable<OfdMarketplaceCardAnswer['card']>;

export async function fetchOfdMarketplaceCard(api: StaffApi): Promise<OfdMarketplaceCardAnswer> {
  return unwrap(await api.client.GET('/v1/owner/fiscal/ofd-marketplace')).data;
}

// PATCH /owner/products/{id}/fiscal (P3-26, menu.manage): only the fiscal fields of a product (kind, MXIK, package code,
// VAT and the variants' `unit_label`); nothing else of the product is touched. A field left out is kept; null or "" clears
// it. 422 `errors.mxik_code` etc. (`data.reason` = "validation").
export type ProductFiscalPatch = JsonRequest<'ownerCatalog.updateFiscal'>;

export function productFiscalPatch(fiscal: ProductFiscalInput): ProductFiscalPatch {
  const patch: ProductFiscalPatch = {};
  if (fiscal.kind !== undefined) patch.kind = fiscal.kind;
  if (fiscal.mxik_code !== undefined) patch.mxik_code = fiscal.mxik_code === '' ? null : fiscal.mxik_code;
  if (fiscal.package_code !== undefined) patch.package_code = fiscal.package_code === '' ? null : fiscal.package_code;
  if (fiscal.vat_rate !== undefined) patch.vat_rate = fiscal.vat_rate === null || fiscal.vat_rate === '' ? null : Number(fiscal.vat_rate);
  return patch;
}

export async function saveProductFiscal(api: StaffApi, productId: number, fiscal: ProductFiscalInput, variants?: ProductFiscalPatch['variants']): Promise<Product> {
  const body = variants === undefined ? productFiscalPatch(fiscal) : { ...productFiscalPatch(fiscal), variants };
  return unwrap(await api.client.PATCH('/v1/owner/products/{id}/fiscal', { params: { path: { id: String(productId) } }, body })).data as unknown as Product;
}

// --- Settings ----------------------------------------------------------------------------------------------------------------

// GET /owner/fiscal/settings (settings.manage, not from a terminal): TIN, tax regime, the fiscal settings with their defaults,
// the drivers and regimes the server knows.
type GeneratedFiscalSettingsView = OkData<'fiscalSettings.show'>;
type GeneratedFiscalCharges = GeneratedFiscalSettingsView['fiscal_settings']['charges'];
// P6-34: the `packaging` charge (the default code of the packaging lines) is read here until the spec is regenerated with it
export type FiscalSettingsView = Omit<GeneratedFiscalSettingsView, 'fiscal_settings'> & {
  fiscal_settings: Omit<GeneratedFiscalSettingsView['fiscal_settings'], 'charges'> & { charges: GeneratedFiscalCharges & { packaging?: GeneratedFiscalCharges['delivery'] } };
};
export type FiscalSettings = FiscalSettingsView['fiscal_settings'];
export type FiscalCharge = FiscalSettings['charges'][FiscalChargeKey];
export type FiscalSettingsInput = JsonRequest<'fiscalSettings.update'>;

export async function fetchFiscalSettings(api: StaffApi): Promise<FiscalSettingsView> {
  return unwrap(await api.client.GET('/v1/owner/fiscal/settings')).data as FiscalSettingsView;
}

// PUT: partial (what is not sent stays). A charge field sent as null goes back to the default. 422 `errors.tin` etc.
export async function saveFiscalSettings(api: StaffApi, input: FiscalSettingsInput): Promise<FiscalSettingsView> {
  return unwrap(await api.client.PUT('/v1/owner/fiscal/settings', { body: input })).data as FiscalSettingsView;
}

// --- Receipts ----------------------------------------------------------------------------------------------------------------

export type FiscalReceiptsPage = OkData<'fiscalReceipt.index'>;
export type FiscalReceipt = FiscalReceiptsPage['data'][number];

// Review L (LH 3): the till put a payment's type right after its sale receipt was registered. A registered receipt is not
// corrected, so the accountant decides: what the receipt says (`registered`) and how the money really came (`paid`).
// Read here until the spec is regenerated with it; an older server sends nothing.
export interface FiscalTenderMark {
  payment_uuid: string;
  registered: string;
  paid: string;
  amount: string;
}

export function readTenderMarks(receipt: object): FiscalTenderMark[] {
  const marks = (receipt as { tender_marks?: unknown }).tender_marks;
  return Array.isArray(marks) ? (marks as FiscalTenderMark[]) : [];
}

export interface FiscalReceiptsQuery {
  // Only the receipts with a tender mark
  tender_changed?: true;
  status?: (typeof FISCAL_RECEIPT_STATUSES_WITH_WITHDRAWN)[number];
  type?: (typeof FISCAL_RECEIPT_TYPES)[number];
  payment_form?: (typeof FISCAL_PAYMENT_FORMS)[number];
  branch_id?: number;
  subject_type?: string;
  subject_id?: number;
  // Days of the store's timezone (YYYY-MM-DD)
  from?: string;
  to?: string;
  page?: number;
  per_page?: number;
}

// GET /owner/fiscal/receipts (finance.view or reports.view): newest first, Laravel pages
export async function fetchFiscalReceipts(api: StaffApi, query: FiscalReceiptsQuery = {}): Promise<FiscalReceiptsPage> {
  return unwrap(await api.client.GET('/v1/owner/fiscal/receipts', { params: { query } })).data;
}

export async function fetchFiscalReceipt(api: StaffApi, uuid: string): Promise<FiscalReceipt> {
  return unwrap(await api.client.GET('/v1/owner/fiscal/receipts/{uuid}', { params: { path: { uuid } } })).data;
}

// POST /owner/fiscal/receipts/{uuid}/retry (settings.manage): a pending or failed receipt goes out again at once.
// 422 `already_issued` for an issued one (or a Payme/Click receipt). With the ways out on, a refused receipt goes with the lines
// today's menu gives; `acceptRegimeChange`: the person's yes after 409 `tax_regime_changed`.
// `message` is the server's word on what came of it: with the ways out on it also says why today's lines could not be taken.
export interface FiscalRetryAnswer {
  receipt: FiscalReceipt;
  message: string;
}

export async function retryFiscalReceipt(api: StaffApi, uuid: string, acceptRegimeChange = false): Promise<FiscalRetryAnswer> {
  const body = acceptRegimeChange ? { body: { accept_regime_change: true } } : {};
  const answer = unwrap(await api.client.POST('/v1/owner/fiscal/receipts/{uuid}/retry', { params: { path: { uuid } }, ...body }));
  return { receipt: answer.data, message: answer.message };
}

// --- The ways out of a refused receipt -----------------------------------------------------------------------------------------

// The server's switch (config fiscal.refused_ways_out) shows in the answer: with it off a receipt carries none of these fields,
// and the screens stay as they were.
export type FiscalFailureKind = 'refused' | 'unanswered' | 'internal';
export type FiscalRevision = NonNullable<FiscalReceipt['revisions']>[number];
export interface FiscalWaysOut {
  // How the last attempt ended; null: nothing failed, or it was not written down then
  failureKind: FiscalFailureKind | null;
  // A send was left without an answer: the provider may hold the receipt
  mayBeRegistered: boolean;
  // It can go again with lines built from today's menu
  canRebuild: boolean;
  // What it held before, the oldest first
  revisions: FiscalRevision[];
  // The receipt of another till that was written down for this one
  manualMark: FiscalManualMark | null;
}
export type FiscalManualMark = NonNullable<FiscalReceipt['manual_mark']>;

export function readWaysOut(receipt: Pick<FiscalReceipt, 'failure_kind' | 'may_be_registered' | 'can_rebuild' | 'revisions' | 'manual_mark'>): FiscalWaysOut | null {
  if (receipt.failure_kind === undefined) return null;
  return { failureKind: receipt.failure_kind, mayBeRegistered: receipt.may_be_registered ?? false, canRebuild: receipt.can_rebuild ?? false, revisions: receipt.revisions ?? [], manualMark: receipt.manual_mark ?? null };
}

// `provider` of a receipt made on another device and written down by a person
export const MANUAL_FISCAL_PROVIDER = 'manual';

// GET /owner/fiscal/receipts/{uuid}/rebuild-preview (settings.manage): the lines as stored and as today's menu gives them;
// nothing is sent. `can_rebuild` false: `blocked_reason` says why.
// `new_lines` and `vat_total.new` are under the regime of the sale's day; `current_regime_vat_total` is there when today's is another
// one (read here until the spec is regenerated with it)
export type FiscalRebuildPreview = OkData<'fiscalRebuildPreview.show'> & { current_regime_vat_total?: string | null };

export async function fetchFiscalRebuildPreview(api: StaffApi, uuid: string): Promise<FiscalRebuildPreview> {
  return unwrap(await api.client.GET('/v1/owner/fiscal/receipts/{uuid}/rebuild-preview', { params: { path: { uuid } } })).data;
}

// "Chek boshqa kassada chiqarilgan"
export interface ManualMarkInput {
  terminal: string;
  number: string;
  // ISO 8601 with its offset
  issuedAt: string;
  // The sum on the paper receipt: the sale's own, else 422 `amount_mismatch`
  amount: string;
  sign?: string;
  reason: string;
  photo?: File | null;
  // The second yes, after 409 `may_be_registered`
  confirmMayBeRegistered?: boolean;
}

// POST /owner/fiscal/receipts/{uuid}/manual (pos.refund): the receipt becomes issued and is never sent. JSON, or a multipart form
// when there is a photo.
export async function markFiscalReceiptManual(api: StaffApi, uuid: string, input: ManualMarkInput, key: string): Promise<FiscalReceipt> {
  const fields = {
    terminal: input.terminal,
    number: input.number,
    issued_at: input.issuedAt,
    amount: input.amount,
    ...(input.sign ? { sign: input.sign } : {}),
    reason: input.reason,
  };
  const params = { path: { uuid }, header: { [IDEMPOTENCY_HEADER]: key } as { 'Idempotency-Key': string } };
  if (!input.photo) {
    const body = { ...fields, ...(input.confirmMayBeRegistered ? { confirm_may_be_registered: true } : {}) };
    return unwrap(await api.client.POST('/v1/owner/fiscal/receipts/{uuid}/manual', { params, body })).data;
  }
  const form = new FormData();
  for (const [name, value] of Object.entries(fields)) form.append(name, value);
  if (input.confirmMayBeRegistered) form.append('confirm_may_be_registered', '1');
  form.append('photo', input.photo);
  return unwrap(await api.client.POST('/v1/owner/fiscal/receipts/{uuid}/manual', { params, body: form as never, bodySerializer: (value: unknown) => value as FormData })).data;
}

// GET /owner/fiscal/receipts/{uuid}/manual/photo (pos.refund): the photo given with the mark, with the session's token (an <img>
// could not send it)
export async function fetchFiscalManualPhoto(api: StaffApi, uuid: string): Promise<Blob> {
  const result = await api.client.GET('/v1/owner/fiscal/receipts/{uuid}/manual/photo', { params: { path: { uuid } }, parseAs: 'blob' });
  if (!result.response.ok) throw new StaffApiError(result.response.status, result.error);
  return result.data as unknown as Blob;
}
