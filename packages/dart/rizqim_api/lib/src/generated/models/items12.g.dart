// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'items12.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Items12 _$Items12FromJson(Map<String, dynamic> json) => Items12(
  ingredientId: (json['ingredient_id'] as num).toInt(),
  minQuantity: json['min_quantity'] as String?,
  unit: json['unit'] == null
      ? null
      : RecipeUnit.fromJson(json['unit'] as String),
);

Map<String, dynamic> _$Items12ToJson(Items12 instance) => <String, dynamic>{
  'ingredient_id': instance.ingredientId,
  'min_quantity': instance.minQuantity,
  'unit': instance.unit,
};
