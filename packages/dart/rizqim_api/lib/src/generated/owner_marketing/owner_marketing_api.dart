// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:dio/dio.dart';
import 'package:retrofit/retrofit.dart';

import '../models/get_v1_owner_marketing_campaigns_response.dart';
import '../models/get_v1_owner_marketing_link_response.dart';
import '../models/patch_v1_owner_marketing_campaigns_id_response.dart';
import '../models/post_v1_owner_marketing_campaigns_id_deactivate_response.dart';
import '../models/post_v1_owner_marketing_campaigns_response.dart';
import '../models/qr_format.dart';
import '../models/v1_owner_marketing_campaigns_id_request_body.dart';
import '../models/v1_owner_marketing_campaigns_request_body.dart';

part 'owner_marketing_api.g.dart';

@RestApi()
abstract class OwnerMarketingApi {
  factory OwnerMarketingApi(Dio dio, {String? baseUrl}) = _OwnerMarketingApi;

  /// The store's campaigns.
  ///
  /// Newest first, each with its `links` and `counts` (as the store link's). `status`: active, scheduled, ended,.
  /// inactive. `limit`: how many campaigns may be switched on at once; `total_limit`: how many a store may have in.
  /// all (they are never deleted). `collecting` as on the link.
  @GET('/v1/owner/marketing/campaigns')
  Future<GetV1OwnerMarketingCampaignsResponse> ownerMarketingCampaigns();

  /// New campaign of the store.
  ///
  /// `name` (2-120), `channel`, `ends_at` (ISO 8601, in the future; empty = no end). The code is made by the server.
  /// and never changes; the link opens this store's page. 422 `campaign_limit`: 20 campaigns are switched on already;.
  /// 422 `campaign_total_limit`: the store has 200 campaigns in all (they are never deleted: reuse one). Audited.
  /// (`marketing.campaign.created`).
  @POST('/v1/owner/marketing/campaigns')
  Future<PostV1OwnerMarketingCampaignsResponse> ownerMarketingStore({
    @Body() required V1OwnerMarketingCampaignsRequestBody body,
  });

  /// Change a campaign of the store.
  ///
  /// `name` and/or `ends_at` (null = no end). The code, the channel and the link never change. 404 for a campaign.
  /// that is not this store's. An `ends_at` that brings an ended campaign back counts it against the limit like a.
  /// new one: 422 `campaign_limit` when 20 others are switched on. Audited (`marketing.campaign.updated`).
  @PATCH('/v1/owner/marketing/campaigns/{id}')
  Future<PatchV1OwnerMarketingCampaignsIdResponse> ownerMarketingUpdate({
    @Path('id') required int id,
    @Body() V1OwnerMarketingCampaignsIdRequestBody? body,
  });

  /// Switch a campaign of the store off.
  ///
  /// Its link stops counting at once: it keeps opening the Mini App (the home page), nothing is counted and no store.
  /// is named for it; what was counted stays. A campaign is never deleted. 404 for a campaign that is not this store's. Audited.
  /// (`marketing.campaign.deactivated`).
  @POST('/v1/owner/marketing/campaigns/{id}/deactivate')
  Future<PostV1OwnerMarketingCampaignsIdDeactivateResponse>
  ownerMarketingDeactivate({@Path('id') required int id});

  /// The store's customer link.
  ///
  /// `links`: the store's own link (`s_<uuid>`) — `miniapp` opens the Mini App on the store's page, `bot` opens the.
  /// bot first (both null while the platform's bot is not configured). `counts`: customers who registered through.
  /// the bare link; `totals`: through the link or any of the store's campaigns. In both: `signups` (new accounts),.
  /// `customers_ordered` and `orders` (this store's delivered orders by those customers) and `revenue` (their total,.
  /// a decimal string). `collecting`: whether counting is switched on platform-wide; while false the link works and.
  /// the counts stay 0.
  @GET('/v1/owner/marketing/link')
  Future<GetV1OwnerMarketingLinkResponse> ownerMarketingLink();

  /// QR code of the store's link.
  ///
  /// The Mini App link as an image: the store's own link, or one of its campaigns' with `campaign_id`. `format`:.
  /// `svg` (default, for print) or `png`. 404 for a campaign that is not this store's; 422 `link_unavailable` while.
  /// the platform's bot is not configured. `campaign_id` is at most 2147483647 (422 beyond it).
  ///
  /// [campaignId] - campaigns.id is a 4-byte integer.
  @GET('/v1/owner/marketing/link/qr')
  Future<dynamic> ownerMarketingQr({
    @Query('campaign_id') int? campaignId,
    @Query('format') QrFormat? format,
  });
}
