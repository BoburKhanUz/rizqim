// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'totals7.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Totals7 _$Totals7FromJson(Map<String, dynamic> json) => Totals7(
  revenue: json['revenue'] as String,
  costedRevenue: json['costed_revenue'] as String,
  uncostedRevenue: json['uncosted_revenue'] as String,
  cost: json['cost'] as String,
  profit: json['profit'] as String,
  foodCostPercent: json['food_cost_percent'] as String?,
  marginPercent: json['margin_percent'] as String?,
  coveragePercent: json['coverage_percent'] as String?,
  uncosted: Uncosted.fromJson(json['uncosted'] as Map<String, dynamic>),
  costSources: CostSources.fromJson(
    json['cost_sources'] as Map<String, dynamic>,
  ),
  discount: json['discount'] as String,
  costedDiscount: json['costed_discount'] as String,
  profitAfterDiscount: json['profit_after_discount'] as String,
);

Map<String, dynamic> _$Totals7ToJson(Totals7 instance) => <String, dynamic>{
  'revenue': instance.revenue,
  'costed_revenue': instance.costedRevenue,
  'uncosted_revenue': instance.uncostedRevenue,
  'cost': instance.cost,
  'profit': instance.profit,
  'food_cost_percent': instance.foodCostPercent,
  'margin_percent': instance.marginPercent,
  'coverage_percent': instance.coveragePercent,
  'uncosted': instance.uncosted,
  'cost_sources': instance.costSources,
  'discount': instance.discount,
  'costed_discount': instance.costedDiscount,
  'profit_after_discount': instance.profitAfterDiscount,
};
