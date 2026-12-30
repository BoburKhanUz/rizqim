// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'mode3.dart';
import 'branches5.dart';

part 'v1_owner_delivery_pricing_request_body.g.dart';

@JsonSerializable()
class V1OwnerDeliveryPricingRequestBody {
  const V1OwnerDeliveryPricingRequestBody({this.mode, this.branches});

  factory V1OwnerDeliveryPricingRequestBody.fromJson(
    Map<String, Object?> json,
  ) => _$V1OwnerDeliveryPricingRequestBodyFromJson(json);

  final Mode3? mode;
  final List<Branches5>? branches;

  Map<String, Object?> toJson() =>
      _$V1OwnerDeliveryPricingRequestBodyToJson(this);
}
