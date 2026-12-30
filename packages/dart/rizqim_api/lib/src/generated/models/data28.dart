// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'zone.dart';
import 'branch2.dart';
import 'eta.dart';

part 'data28.g.dart';

@JsonSerializable()
class Data28 {
  const Data28({
    required this.zone,
    required this.branch,
    required this.deliveryPrice,
    required this.minOrderAmount,
    required this.freeDeliveryApplies,
    required this.meetsMinOrder,
    required this.eta,
    this.pricing,
    this.distanceKm,
    this.deliveryBy,
  });

  factory Data28.fromJson(Map<String, Object?> json) => _$Data28FromJson(json);

  final Zone? zone;
  final Branch2 branch;
  @JsonKey(name: 'delivery_price')
  final String deliveryPrice;
  @JsonKey(name: 'min_order_amount')
  final String minOrderAmount;
  @JsonKey(name: 'free_delivery_applies')
  final bool freeDeliveryApplies;
  @JsonKey(name: 'meets_min_order')
  final bool? meetsMinOrder;
  final Eta? eta;
  final String? pricing;
  @JsonKey(name: 'distance_km')
  final num? distanceKm;
  @JsonKey(name: 'delivery_by')
  final String? deliveryBy;

  Map<String, Object?> toJson() => _$Data28ToJson(this);
}
