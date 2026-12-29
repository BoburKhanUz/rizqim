// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:dio/dio.dart';
import 'package:retrofit/retrofit.dart';

import '../models/delete_v1_area_demand_response.dart';
import '../models/get_v1_area_demand_response.dart';
import '../models/get_v1_stores_response.dart';
import '../models/post_v1_area_demand_response.dart';
import '../models/post_v1_stores_store_id_rate_response.dart';
import '../models/v1_area_demand_request_body.dart';
import '../models/v1_stores_store_id_rate_request_body.dart';

part 'stores_api.g.dart';

@RestApi()
abstract class StoresApi {
  factory StoresApi(Dio dio, {String? baseUrl}) = _StoresApi;

  /// My request for a point.
  ///
  /// Whether the customer has asked to be told when a store opens at this point (`requested`), and whether new.
  /// requests are taken at all (`available`: false hides the button). `lat` and `lng` are the point as it is stored:.
  /// rounded to 0.001 degree (about 100 m).
  ///
  /// [lat] - Latitude of the pin.
  ///
  /// [lng] - Longitude of the pin.
  @GET('/v1/area-demand')
  Future<GetV1AreaDemandResponse> areaDemandShow({
    @Query('lat') required num lat,
    @Query('lng') required num lng,
  });

  /// Tell me when a store opens here.
  ///
  /// Stores one open request per customer and point (the pin rounded to about 100 m; the exact pin is not kept).
  /// `region` and `district` are a hint: each is kept only when it names a row of `GET /locations` (any spelling the.
  /// geocoder uses; switched on or not), as that row's name; any other text is dropped. Idempotent: asking again answers the same request.
  /// (200; the first time 201). When a store's delivery area starts covering the point, the customer gets one.
  /// Telegram message and the request is closed. 409 `area_covered` when a store already delivers there, 503.
  /// `area_demand_disabled` when requests are switched off.
  @POST('/v1/area-demand')
  Future<PostV1AreaDemandResponse> areaDemandStore({
    @Body() required V1AreaDemandRequestBody body,
  });

  /// Take my request back.
  ///
  /// Cancels the customer's open request for the point. Nothing to cancel answers the same.
  ///
  /// [lat] - Latitude of the pin.
  ///
  /// [lng] - Longitude of the pin.
  @DELETE('/v1/area-demand')
  Future<DeleteV1AreaDemandResponse> areaDemandDestroy({
    @Query('lat') required num lat,
    @Query('lng') required num lng,
  });

  /// Stores near the customer.
  ///
  /// Active stores with a branch that delivers to the point (nearest first, `min_distance` in km), or with a branch.
  /// in the region/district. Without parameters the user's default address is used. Cash is shown as disabled when.
  /// the customer may not pay cash.
  ///
  /// Wave M2: answered from the marketplace read model (App\Domain\Marketplace\MarketplaceBrowse, docs/API.md "Market.
  ///      * o'qish modeli"): the same cards plus `accepting_orders` (open now, not order-locked, reachable). Open now: one.
  /// of its branches (`branches[].is_open`) takes orders at this hour; `opens_at` ("09:00" or null): when a closed one opens. With `page` or.
  /// `per_page` one page is answered, with `meta` {page, per_page, total, last_page}; without them every store, as.
  /// before. `for=checkout` (the cart) reads the database, as before. This method is the read model's fallback.
  ///
  /// Wave X7: `fulfilment=pickup` is answered before this method, with or without the read model.
  /// (MarketplaceBrowse::pickup, App\Domain\Marketplace\PickupDirectory): the nearest open stores that take pickup.
  /// orders, for a pin nobody delivers to.
  ///
  /// [page] - Wave M2: the page (from 1); with it or `per_page` the answer is one page and carries `meta`.
  ///
  /// [perPage] - Wave M2: stores per page (default 20, at most 50).
  ///
  /// [lat] - Latitude of the delivery point (with `lng`).
  ///
  /// [lng] - Longitude of the delivery point (with `lat`).
  ///
  /// [regionId] - Without coordinates: stores with a branch in this region.
  ///
  /// [districtId] - Without coordinates: stores with a branch in this district.
  ///
  /// [fulfilment] - Wave X7: `pickup` lists the nearest open stores that take pickup orders instead (no delivery-area filter; `lat` and `lng` required): the same cards, nearest first, each with `min_distance` (km) and `pickup_branch_id`. For a pin nobody delivers to.
  ///
  /// [radiusKm] - With `fulfilment=pickup`: how far to look (default 50, at most 100).
  ///
  /// [limit] - With `fulfilment=pickup`: how many stores (default 5, at most 20).
  ///
  /// [ifNoneMatch] - Optional: the ETag of the last 200 answer. While nothing it depends on has changed the answer is 304 with no body: keep the last body and the time it was received.
  @GET('/v1/stores')
  Future<GetV1StoresResponse> storeIndex({
    @Query('page') int? page,
    @Query('per_page') int? perPage,
    @Query('lat') num? lat,
    @Query('lng') num? lng,
    @Query('region_id') int? regionId,
    @Query('district_id') int? districtId,
    @Query('fulfilment') String? fulfilment,
    @Query('radius_km') num? radiusKm,
    @Query('limit') int? limit,
    @Header('If-None-Match') String? ifNoneMatch,
  });

  /// Rate a store.
  ///
  /// Only the customer who placed the order, for a delivered order of this store, once per order (400 when this order.
  /// was already rated; a rating is not edited). Staff accounts of any store are refused (403). A missing order and.
  /// somebody else's order (or an order of another store) answer the same 404; 422 while the order is not delivered.
  /// Returns the store's new average and count, recomputed from the stored ratings (wave Q1: without the ones a.
  /// team member hid on legal grounds). A review is kept for good: it outlives its author's account and its store.
  @POST('/v1/stores/{storeId}/rate')
  Future<PostV1StoresStoreIdRateResponse> storeRatingRate({
    @Path('storeId') required int storeId,
    @Body() required V1StoresStoreIdRateRequestBody body,
  });
}
