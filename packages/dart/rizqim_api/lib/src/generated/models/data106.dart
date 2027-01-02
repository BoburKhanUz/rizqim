// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'packaging_lines.dart';

part 'data106.g.dart';

@JsonSerializable()
class Data106 {
  const Data106({
    required this.subtotal,
    required this.discount,
    required this.deliveryPrice,
    required this.packagingAmount,
    required this.packagingLines,
    required this.total,
    required this.branchId,
    required this.minOrderAmount,
    required this.meetsMinOrder,
    this.keshbekHeldUntil,
  });

  factory Data106.fromJson(Map<String, Object?> json) =>
      _$Data106FromJson(json);

  final String subtotal;
  final String discount;
  @JsonKey(name: 'delivery_price')
  final String deliveryPrice;
  @JsonKey(name: 'packaging_amount')
  final String packagingAmount;
  @JsonKey(name: 'packaging_lines')
  final List<PackagingLines> packagingLines;
  final String total;
  @JsonKey(name: 'branch_id')
  final int branchId;
  @JsonKey(name: 'min_order_amount')
  final String minOrderAmount;
  @JsonKey(name: 'meets_min_order')
  final bool meetsMinOrder;
  @JsonKey(name: 'keshbek_held_until')
  final String? keshbekHeldUntil;

  Map<String, Object?> toJson() => _$Data106ToJson(this);
}
