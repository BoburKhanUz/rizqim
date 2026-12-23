// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'uncosted.dart';
import 'cost_sources.dart';

part 'totals7.g.dart';

@JsonSerializable()
class Totals7 {
  const Totals7({
    required this.revenue,
    required this.costedRevenue,
    required this.uncostedRevenue,
    required this.cost,
    required this.profit,
    required this.foodCostPercent,
    required this.marginPercent,
    required this.coveragePercent,
    required this.uncosted,
    required this.costSources,
    required this.discount,
    required this.costedDiscount,
    required this.profitAfterDiscount,
  });

  factory Totals7.fromJson(Map<String, Object?> json) =>
      _$Totals7FromJson(json);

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
  final Uncosted uncosted;
  @JsonKey(name: 'cost_sources')
  final CostSources costSources;
  final String discount;
  @JsonKey(name: 'costed_discount')
  final String costedDiscount;
  @JsonKey(name: 'profit_after_discount')
  final String profitAfterDiscount;

  Map<String, Object?> toJson() => _$Totals7ToJson(this);
}
