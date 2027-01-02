// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data178.dart';

part 'get_v1_owner_delivery_pricing_table_response.g.dart';

@JsonSerializable()
class GetV1OwnerDeliveryPricingTableResponse {
  const GetV1OwnerDeliveryPricingTableResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory GetV1OwnerDeliveryPricingTableResponse.fromJson(
    Map<String, Object?> json,
  ) => _$GetV1OwnerDeliveryPricingTableResponseFromJson(json);

  final bool success;
  final String message;
  final List<Data178> data;

  Map<String, Object?> toJson() =>
      _$GetV1OwnerDeliveryPricingTableResponseToJson(this);
}
