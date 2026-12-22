// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'rows6.g.dart';

@JsonSerializable()
class Rows6 {
  const Rows6({
    required this.key,
    required this.date,
    required this.productVariantId,
    required this.name,
    required this.variantName,
    required this.categoryId,
    required this.categoryName,
    required this.unit,
    required this.quantity,
    required this.revenue,
    required this.costedRevenue,
    required this.uncostedRevenue,
    required this.cost,
    required this.profit,
    required this.foodCostPercent,
    required this.marginPercent,
    required this.coveragePercent,
  });

  factory Rows6.fromJson(Map<String, Object?> json) => _$Rows6FromJson(json);

  final String key;
  final String? date;
  @JsonKey(name: 'product_variant_id')
  final int? productVariantId;
  final String name;
  @JsonKey(name: 'variant_name')
  final String? variantName;
  @JsonKey(name: 'category_id')
  final int? categoryId;
  @JsonKey(name: 'category_name')
  final String? categoryName;
  final String? unit;
  final String? quantity;
  final String revenue;
  @JsonKey(name: 'costed_revenue')
  final String costedRevenue;
  @JsonKey(name: 'uncosted_revenue')
  final String uncostedRevenue;
  final String cost;
  final String profit;
  @JsonKey(name: 'food_cost_percent')
  final String? foodCostPercent;
  @JsonKey(name: 'margin_percent')
  final String? marginPercent;
  @JsonKey(name: 'coverage_percent')
  final String? coveragePercent;

  Map<String, Object?> toJson() => _$Rows6ToJson(this);
}
