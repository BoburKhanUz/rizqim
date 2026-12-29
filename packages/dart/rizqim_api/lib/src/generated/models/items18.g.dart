// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'items18.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Items18 _$Items18FromJson(Map<String, dynamic> json) => Items18(
  ingredientId: (json['ingredient_id'] as num).toInt(),
  minQuantity: json['min_quantity'] as String?,
  unit: json['unit'] == null
      ? null
      : RecipeUnit.fromJson(json['unit'] as String),
);

Map<String, dynamic> _$Items18ToJson(Items18 instance) => <String, dynamic>{
  'ingredient_id': instance.ingredientId,
  'min_quantity': instance.minQuantity,
  'unit': instance.unit,
};
