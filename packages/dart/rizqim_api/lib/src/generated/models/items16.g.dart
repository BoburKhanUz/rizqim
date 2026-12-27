// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'items16.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Items16 _$Items16FromJson(Map<String, dynamic> json) => Items16(
  ingredientId: (json['ingredient_id'] as num).toInt(),
  minQuantity: json['min_quantity'] as String?,
  unit: json['unit'] == null
      ? null
      : RecipeUnit.fromJson(json['unit'] as String),
);

Map<String, dynamic> _$Items16ToJson(Items16 instance) => <String, dynamic>{
  'ingredient_id': instance.ingredientId,
  'min_quantity': instance.minQuantity,
  'unit': instance.unit,
};
