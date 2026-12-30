// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'items10.dart';
import 'type4.dart';

part 'v1_orders_preview_request_body.g.dart';

@JsonSerializable()
class V1OrdersPreviewRequestBody {
  const V1OrdersPreviewRequestBody({
    required this.storeId,
    required this.items,
    required this.type,
    this.branchId,
    this.latitude,
    this.longitude,
    this.promoCode,
    this.pickupAt,
  });

  factory V1OrdersPreviewRequestBody.fromJson(Map<String, Object?> json) =>
      _$V1OrdersPreviewRequestBodyFromJson(json);

  @JsonKey(name: 'store_id')
  final int storeId;
  final List<Items10> items;
  final Type4 type;
  @JsonKey(name: 'branch_id')
  final int? branchId;
  final num? latitude;
  final num? longitude;
  @JsonKey(name: 'promo_code')
  final String? promoCode;
  @JsonKey(name: 'pickup_at')
  final DateTime? pickupAt;

  Map<String, Object?> toJson() => _$V1OrdersPreviewRequestBodyToJson(this);
}
