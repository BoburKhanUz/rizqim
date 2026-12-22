// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'rows.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Rows _$RowsFromJson(Map<String, dynamic> json) => Rows(
  productId: (json['product_id'] as num).toInt(),
  productName: json['product_name'] as String,
  categoryId: (json['category_id'] as num?)?.toInt(),
  categoryName: json['category_name'] as String?,
  variantId: (json['variant_id'] as num).toInt(),
  variantName: json['variant_name'] as String?,
  unit: json['unit'] as String,
  price: json['price'] as String,
  status: json['status'] as String,
  unitCost: json['unit_cost'] as String?,
  foodCostPercent: json['food_cost_percent'] as String?,
  margin: json['margin'] as String?,
  marginPercent: json['margin_percent'] as String?,
  lossMaking: json['loss_making'] as bool,
  missing: (json['missing'] as List<dynamic>)
      .map((e) => (e as num).toInt())
      .toList(),
  inherited: json['inherited'] as bool,
  recipeTarget: json['recipe_target'] as String?,
  recipeTargetId: (json['recipe_target_id'] as num?)?.toInt(),
  versionNo: (json['version_no'] as num?)?.toInt(),
  sharedRecipeWarning: json['shared_recipe_warning'] as bool,
);

Map<String, dynamic> _$RowsToJson(Rows instance) => <String, dynamic>{
  'product_id': instance.productId,
  'product_name': instance.productName,
  'category_id': instance.categoryId,
  'category_name': instance.categoryName,
  'variant_id': instance.variantId,
  'variant_name': instance.variantName,
  'unit': instance.unit,
  'price': instance.price,
  'status': instance.status,
  'unit_cost': instance.unitCost,
  'food_cost_percent': instance.foodCostPercent,
  'margin': instance.margin,
  'margin_percent': instance.marginPercent,
  'loss_making': instance.lossMaking,
  'missing': instance.missing,
  'inherited': instance.inherited,
  'recipe_target': instance.recipeTarget,
  'recipe_target_id': instance.recipeTargetId,
  'version_no': instance.versionNo,
  'shared_recipe_warning': instance.sharedRecipeWarning,
};
