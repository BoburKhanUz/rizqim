// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:dio/dio.dart';
import 'package:retrofit/retrofit.dart';

import '../models/get_v1_owner_delivery_pricing_response.dart';
import '../models/get_v1_owner_delivery_pricing_table_response.dart';
import '../models/put_v1_owner_delivery_pricing_response.dart';
import '../models/v1_owner_delivery_pricing_request_body.dart';

part 'owner_delivery_pricing_api.g.dart';

@RestApi()
abstract class OwnerDeliveryPricingApi {
  factory OwnerDeliveryPricingApi(Dio dio, {String? baseUrl}) =
      _OwnerDeliveryPricingApi;

  /// How deliveries are priced.
  ///
  /// `mode`: what is in force; `chosen`: what the owner chose (null: nothing yet: zones when the store has an active one,.
  /// else the one fee). Each branch with its numbers (`own: false`: it has none and goes by those of `branch_id`) and what.
  /// 1, 3, 5 and 10 km cost by them (`reachable: false`: beyond the branch's radius). Money is a string with two decimals.
  @GET('/v1/owner/delivery-pricing')
  Future<GetV1OwnerDeliveryPricingResponse> deliveryPricingShow();

  /// Save how deliveries are priced.
  ///
  /// `mode`, `branches` or both, saved together. A branch's `base_fee` and `max_fee` are multiples of 500 so'm, `max_fee` is.
  /// not below `base_fee`; `included_km` has at most one decimal; `per_km_fee` is in whole so'm. Changed numbers become a.
  /// new version; orders already placed keep their price. How far a branch delivers is its `radius_km`. Zones are kept when.
  /// another way is chosen. 422 `tariff_required`: `distance` was chosen and no branch has numbers.
  @PUT('/v1/owner/delivery-pricing')
  Future<PutV1OwnerDeliveryPricingResponse> deliveryPricingUpdate({
    @Body() V1OwnerDeliveryPricingRequestBody? body,
  });

  /// Price table of typed numbers.
  ///
  /// What 1, 3, 5 and 10 km would cost by the four numbers, before they are saved: nothing is written. With `branch_id`.
  /// each row says whether that branch's radius reaches it.
  @GET('/v1/owner/delivery-pricing/table')
  Future<GetV1OwnerDeliveryPricingTableResponse> deliveryPricingTable({
    @Query('base_fee') required num baseFee,
    @Query('included_km') required num includedKm,
    @Query('per_km_fee') required num perKmFee,
    @Query('max_fee') required num maxFee,
    @Query('branch_id') int? branchId,
  });
}
