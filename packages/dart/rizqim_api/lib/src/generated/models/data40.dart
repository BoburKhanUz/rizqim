// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'packaging_lines.dart';

part 'data40.g.dart';

@JsonSerializable()
class Data40 {
  const Data40({
    required this.subtotal,
    required this.discount,
    required this.deliveryPrice,
    required this.packagingAmount,
    required this.packagingLines,
    required this.total,
    required this.branchId,
    required this.minOrderAmount,
    required this.meetsMinOrder,
  });

  factory Data40.fromJson(Map<String, Object?> json) => _$Data40FromJson(json);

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

  Map<String, Object?> toJson() => _$Data40ToJson(this);
}
