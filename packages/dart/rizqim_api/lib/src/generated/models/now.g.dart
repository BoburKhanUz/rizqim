// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'now.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Now _$NowFromJson(Map<String, dynamic> json) => Now(
  dishes: (json['dishes'] as num).toInt(),
  withRecipe: (json['with_recipe'] as num).toInt(),
  noRecipe: (json['no_recipe'] as num).toInt(),
  priceMissing: (json['price_missing'] as num).toInt(),
  lossMaking: (json['loss_making'] as num).toInt(),
  avgFoodCostPercent: json['avg_food_cost_percent'] as String?,
);

Map<String, dynamic> _$NowToJson(Now instance) => <String, dynamic>{
  'dishes': instance.dishes,
  'with_recipe': instance.withRecipe,
  'no_recipe': instance.noRecipe,
  'price_missing': instance.priceMissing,
  'loss_making': instance.lossMaking,
  'avg_food_cost_percent': instance.avgFoodCostPercent,
};
