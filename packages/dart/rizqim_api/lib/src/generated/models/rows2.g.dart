// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'rows2.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Rows2 _$Rows2FromJson(Map<String, dynamic> json) => Rows2(
  productId: (json['product_id'] as num).toInt(),
  productName: json['product_name'] as String,
  categoryId: (json['category_id'] as num?)?.toInt(),
  categoryName: json['category_name'] as String?,
  variantId: (json['variant_id'] as num).toInt(),
  variantName: json['variant_name'] as String?,
  unit: json['unit'] as String,
  price: json['price'] as String,
  inherited: json['inherited'] as bool,
  recipeTarget: json['recipe_target'] as String?,
  recipeTargetId: (json['recipe_target_id'] as num?)?.toInt(),
  versionNo: (json['version_no'] as num?)?.toInt(),
  statusNow: json['status_now'] as String,
  statusIf: json['status_if'] as String,
  unitCostNow: json['unit_cost_now'] as String?,
  unitCostIf: json['unit_cost_if'] as String?,
  foodCostPercentNow: json['food_cost_percent_now'] as String?,
  foodCostPercentIf: json['food_cost_percent_if'] as String?,
  marginNow: json['margin_now'] as String?,
  marginIf: json['margin_if'] as String?,
  marginPercentNow: json['margin_percent_now'] as String?,
  marginPercentIf: json['margin_percent_if'] as String?,
  delta: json['delta'] as String?,
  affected: json['affected'] as bool,
);

Map<String, dynamic> _$Rows2ToJson(Rows2 instance) => <String, dynamic>{
  'product_id': instance.productId,
  'product_name': instance.productName,
  'category_id': instance.categoryId,
  'category_name': instance.categoryName,
  'variant_id': instance.variantId,
  'variant_name': instance.variantName,
  'unit': instance.unit,
  'price': instance.price,
  'inherited': instance.inherited,
  'recipe_target': instance.recipeTarget,
  'recipe_target_id': instance.recipeTargetId,
  'version_no': instance.versionNo,
  'status_now': instance.statusNow,
  'status_if': instance.statusIf,
  'unit_cost_now': instance.unitCostNow,
  'unit_cost_if': instance.unitCostIf,
  'food_cost_percent_now': instance.foodCostPercentNow,
  'food_cost_percent_if': instance.foodCostPercentIf,
  'margin_now': instance.marginNow,
  'margin_if': instance.marginIf,
  'margin_percent_now': instance.marginPercentNow,
  'margin_percent_if': instance.marginPercentIf,
  'delta': instance.delta,
  'affected': instance.affected,
};
