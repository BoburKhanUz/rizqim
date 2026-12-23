// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'dishes4.g.dart';

@JsonSerializable()
class Dishes4 {
  const Dishes4({
    required this.productVariantId,
    required this.productName,
    required this.variantName,
    required this.quantity,
    required this.lines,
    required this.lastSoldAt,
    this.revenue,
  });

  factory Dishes4.fromJson(Map<String, Object?> json) =>
      _$Dishes4FromJson(json);

  @JsonKey(name: 'product_variant_id')
  final int productVariantId;
  @JsonKey(name: 'product_name')
  final String productName;
  @JsonKey(name: 'variant_name')
  final String? variantName;
  final String quantity;
  final int lines;
  @JsonKey(name: 'last_sold_at')
  final String? lastSoldAt;
  final String? revenue;

  Map<String, Object?> toJson() => _$Dishes4ToJson(this);
}
