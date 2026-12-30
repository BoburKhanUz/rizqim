// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data148.dart';

part 'get_v1_owner_delivery_pricing_response.g.dart';

@JsonSerializable()
class GetV1OwnerDeliveryPricingResponse {
  const GetV1OwnerDeliveryPricingResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory GetV1OwnerDeliveryPricingResponse.fromJson(
    Map<String, Object?> json,
  ) => _$GetV1OwnerDeliveryPricingResponseFromJson(json);

  final bool success;
  final String message;
  final Data148 data;

  Map<String, Object?> toJson() =>
      _$GetV1OwnerDeliveryPricingResponseToJson(this);
}
