// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:dio/dio.dart';
import 'package:retrofit/retrofit.dart';

import '../models/get_v1_owner_marketing_campaigns_id_report_response.dart';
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

  /// Report of a campaign of the store.
  ///
  /// One campaign by day, for the days `from`..`to` (YYYY-MM-DD, the store's calendar, at most 366 days). `series`.
  /// has every day: `signups` (accounts whose first touch was the campaign, created that day), `orders` and.
  /// `revenue` (this store's delivered orders placed that day by the campaign's customers — orders the customer.
  /// placed in the Mini App or the mobile app, never an order opened at the till; revenue is their total, a decimal.
  /// string) by the store's own calendar (`period.timezone`), and `visits` (Mini App sessions opened by the.
  /// campaign's link), which are counted once an hour by Asia/Tashkent days whatever the store's timezone: for a.
  /// store in another timezone a day's `visits` are those of the Tashkent day with the same date. `totals` are the.
  /// sums of the days, and `customers_ordered` is how many different customers placed those orders. Counts only: no.
  /// customer is named; RIZQIM's commission, the campaign's cost and other stores' orders are never in it.
  /// `collecting` false: counting is switched off platform-wide and everything is 0. 404 for a campaign that is not.
  /// this store's. 403 `staff_session_not_allowed` from a staff PIN session on a terminal (a money view, as the.
  /// day report); 403 `store_wide_report` for a caller bound to one branch.
  ///
  /// [from] - Birinchi kun (YYYY-MM-DD).
  ///
  /// [to] - Oxirgi kun (YYYY-MM-DD), ko'pi bilan 366 kun.
  @GET('/v1/owner/marketing/campaigns/{id}/report')
  Future<GetV1OwnerMarketingCampaignsIdReportResponse> ownerMarketingReport({
    @Path('id') required int id,
    @Query('from') required String from,
    @Query('to') required String to,
  });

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
