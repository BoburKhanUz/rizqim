'use client';

import { useMutation, useQuery, useQueryClient, type QueryClient } from '@tanstack/react-query';
import { ReportDownloadError, StaffApiError, unwrap, useStaffApi, type StaffApi } from '@rizqim/staff';

// The store's own marketing (docs/API.md "owner/marketing"): its customer link, the QR code of it and its own campaigns.
// Counts and the revenue are the server's own (revenue is a decimal string); nothing here adds or rounds.

export type CampaignChannel = 'store_qr' | 'instagram' | 'flyer' | 'influencer' | 'other';
export const CAMPAIGN_CHANNELS: readonly CampaignChannel[] = ['store_qr', 'instagram', 'flyer', 'influencer', 'other'];
export type CampaignStatus = 'active' | 'scheduled' | 'ended' | 'inactive';
export type QrFormat = 'png' | 'svg';

export interface MarketingCounts {
  signups: number;
  customers_ordered: number;
  orders: number;
  revenue: string;
}

export interface StoreLink {
  links: { miniapp: string | null; bot: string | null };
  counts: MarketingCounts;
  totals: MarketingCounts;
  collecting: boolean;
}

export interface Campaign {
  id: number;
  code: string;
  name: string;
  channel: CampaignChannel | string;
  channel_label: string;
  starts_at: string | null;
  ends_at: string | null;
  is_active: boolean;
  status: CampaignStatus | string;
  status_label: string;
  links: { miniapp: string | null; bot: string | null };
  counts: MarketingCounts;
  created_at: string | null;
}

export interface CampaignList {
  data: Campaign[];
  limit: number;
  total_limit: number;
  collecting: boolean;
}

export interface CampaignInput {
  name: string;
  channel: CampaignChannel;
  ends_at: string | null;
}

// Keys sit under ['owner', ...] like the other owner screens', so a sign-out clears them all
export const marketingKeys = {
  all: ['owner', 'marketing'] as const,
  link: ['owner', 'marketing', 'link'] as const,
  campaigns: ['owner', 'marketing', 'campaigns'] as const,
  qr: (campaignId: number | null, format: QrFormat) => ['owner', 'marketing', 'qr', campaignId, format] as const,
};

export function useStoreLink(enabled = true) {
  const api = useStaffApi();
  return useQuery({
    enabled,
    queryKey: marketingKeys.link,
    // A refusal (403 store_wide_report) is an answer, not a flaky network
    retry: false,
    queryFn: async (): Promise<StoreLink> => unwrap(await api.client.GET('/v1/owner/marketing/link')).data as StoreLink,
  });
}

export function useCampaigns(enabled = true) {
  const api = useStaffApi();
  return useQuery({
    enabled,
    queryKey: marketingKeys.campaigns,
    retry: false,
    queryFn: async (): Promise<CampaignList> => unwrap(await api.client.GET('/v1/owner/marketing/campaigns')).data as CampaignList,
  });
}

export interface QrFile {
  blob: Blob;
  filename: string;
}

export const qrFilename = (campaignId: number | null, format: QrFormat): string => `rizqim-qr-${campaignId ?? 'restoran'}.${format}`;

function filenameFrom(header: string | null): string | undefined {
  return /filename\s*=\s*"?([^";]+)"?/i.exec(header ?? '')?.[1]?.trim() || undefined;
}

// GET /owner/marketing/link/qr: the image as a Blob, fetched with the session's token (an <img src> could not carry it)
export async function fetchQr(api: StaffApi, campaignId: number | null, format: QrFormat): Promise<QrFile> {
  const query = { format, ...(campaignId !== null ? { campaign_id: campaignId } : {}) };
  const result = await api.client.GET('/v1/owner/marketing/link/qr', { params: { query }, parseAs: 'blob' });
  if (!result.response.ok) throw new ReportDownloadError(result.response.status, result.error);
  return { blob: result.data as unknown as Blob, filename: filenameFrom(result.response.headers.get('Content-Disposition')) ?? qrFilename(campaignId, format) };
}

// The picture on screen: the SVG of the link (or of one campaign)
export function useQrPreview(campaignId: number | null, enabled = true) {
  const api = useStaffApi();
  return useQuery({ enabled, queryKey: marketingKeys.qr(campaignId, 'svg'), retry: false, staleTime: 5 * 60_000, queryFn: () => fetchQr(api, campaignId, 'svg') });
}

export function useDownloadQr(options: { onSuccess?: (file: QrFile) => void; onError?: (error: unknown) => void } = {}) {
  const api = useStaffApi();
  return useMutation({ ...options, mutationFn: (input: { campaignId: number | null; format: QrFormat }) => fetchQr(api, input.campaignId, input.format) });
}

// A change moves the numbers and the rows, never the picture of the link: the QR preview is not refetched
function invalidateLists(queryClient: QueryClient): void {
  void queryClient.invalidateQueries({ queryKey: marketingKeys.campaigns });
  void queryClient.invalidateQueries({ queryKey: marketingKeys.link });
}

export function useCreateCampaign(options: { onSuccess?: (campaign: Campaign) => void } = {}) {
  const api = useStaffApi();
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: async (input: CampaignInput): Promise<Campaign> => (unwrap(await api.client.POST('/v1/owner/marketing/campaigns', { body: input })) as unknown as { data: Campaign }).data,
    onSuccess: (campaign) => {
      invalidateLists(queryClient);
      options.onSuccess?.(campaign);
    },
  });
}

export function useUpdateCampaign(options: { onSuccess?: (campaign: Campaign) => void } = {}) {
  const api = useStaffApi();
  const queryClient = useQueryClient();
  return useMutation({
    // Only what changed goes to the server (a field left out stays as it is)
    mutationFn: async ({ id, ...body }: { id: number; name?: string; ends_at?: string | null }): Promise<Campaign> =>
      unwrap(await api.client.PATCH('/v1/owner/marketing/campaigns/{id}', { params: { path: { id } }, body })).data as unknown as Campaign,
    onSuccess: (campaign) => {
      invalidateLists(queryClient);
      options.onSuccess?.(campaign);
    },
  });
}

export function useDeactivateCampaign(options: { onSuccess?: (campaign: Campaign) => void } = {}) {
  const api = useStaffApi();
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: async (id: number): Promise<Campaign> => unwrap(await api.client.POST('/v1/owner/marketing/campaigns/{id}/deactivate', { params: { path: { id } } })).data as unknown as Campaign,
    onSuccess: (campaign) => {
      invalidateLists(queryClient);
      options.onSuccess?.(campaign);
    },
  });
}

// The 422 `reason`s the server names for the limits
export const marketingReason = (error: unknown): string | undefined => (error instanceof StaffApiError ? error.reason : undefined);
