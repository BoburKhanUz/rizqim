// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'rows6.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Rows6 _$Rows6FromJson(Map<String, dynamic> json) => Rows6(
  key: json['key'] as String,
  date: json['date'] as String?,
  productVariantId: (json['product_variant_id'] as num?)?.toInt(),
  name: json['name'] as String,
  variantName: json['variant_name'] as String?,
  categoryId: (json['category_id'] as num?)?.toInt(),
  categoryName: json['category_name'] as String?,
  unit: json['unit'] as String?,
  quantity: json['quantity'] as String?,
  revenue: json['revenue'] as String,
  costedRevenue: json['costed_revenue'] as String,
  uncostedRevenue: json['uncosted_revenue'] as String,
  cost: json['cost'] as String,
  profit: json['profit'] as String,
  foodCostPercent: json['food_cost_percent'] as String?,
  marginPercent: json['margin_percent'] as String?,
  coveragePercent: json['coverage_percent'] as String?,
);

Map<String, dynamic> _$Rows6ToJson(Rows6 instance) => <String, dynamic>{
  'key': instance.key,
  'date': instance.date,
  'product_variant_id': instance.productVariantId,
  'name': instance.name,
  'variant_name': instance.variantName,
  'category_id': instance.categoryId,
  'category_name': instance.categoryName,
  'unit': instance.unit,
  'quantity': instance.quantity,
  'revenue': instance.revenue,
  'costed_revenue': instance.costedRevenue,
  'uncosted_revenue': instance.uncostedRevenue,
  'cost': instance.cost,
  'profit': instance.profit,
  'food_cost_percent': instance.foodCostPercent,
  'margin_percent': instance.marginPercent,
  'coverage_percent': instance.coveragePercent,
};
