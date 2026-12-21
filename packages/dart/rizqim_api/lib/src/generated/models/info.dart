// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'by_method.dart';

part 'info.g.dart';

@JsonSerializable()
class Info {
  const Info({
    required this.deliveredCount,
    required this.revenue,
    required this.platformCollected,
    required this.storeCollected,
    required this.byMethod,
    required this.discounts,
    required this.deliveryFees,
    required this.partiallyRefunded,
  });

  factory Info.fromJson(Map<String, Object?> json) => _$InfoFromJson(json);

  @JsonKey(name: 'delivered_count')
  final int deliveredCount;
  final String revenue;
  @JsonKey(name: 'platform_collected')
  final String platformCollected;
  @JsonKey(name: 'store_collected')
  final String storeCollected;
  @JsonKey(name: 'by_method')
  final List<ByMethod> byMethod;
  final String discounts;
  @JsonKey(name: 'delivery_fees')
  final String deliveryFees;
  @JsonKey(name: 'partially_refunded')
  final String partiallyRefunded;

  Map<String, Object?> toJson() => _$InfoToJson(this);
}
