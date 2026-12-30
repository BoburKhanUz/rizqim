// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'items21.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Items21 _$Items21FromJson(Map<String, dynamic> json) => Items21(
  ingredientId: (json['ingredient_id'] as num).toInt(),
  minQuantity: json['min_quantity'] as String?,
  unit: json['unit'] == null
      ? null
      : RecipeUnit.fromJson(json['unit'] as String),
);

Map<String, dynamic> _$Items21ToJson(Items21 instance) => <String, dynamic>{
  'ingredient_id': instance.ingredientId,
  'min_quantity': instance.minQuantity,
  'unit': instance.unit,
};
