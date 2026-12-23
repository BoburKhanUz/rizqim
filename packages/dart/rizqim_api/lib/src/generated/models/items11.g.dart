// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'items11.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Items11 _$Items11FromJson(Map<String, dynamic> json) => Items11(
  ingredientId: (json['ingredient_id'] as num).toInt(),
  minQuantity: json['min_quantity'] as String?,
  unit: json['unit'] == null
      ? null
      : RecipeUnit.fromJson(json['unit'] as String),
);

Map<String, dynamic> _$Items11ToJson(Items11 instance) => <String, dynamic>{
  'ingredient_id': instance.ingredientId,
  'min_quantity': instance.minQuantity,
  'unit': instance.unit,
};
