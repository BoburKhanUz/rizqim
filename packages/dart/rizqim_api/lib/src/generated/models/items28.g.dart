// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'items28.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Items28 _$Items28FromJson(Map<String, dynamic> json) => Items28(
  ingredientId: (json['ingredient_id'] as num).toInt(),
  minQuantity: json['min_quantity'] as String?,
  unit: json['unit'] == null
      ? null
      : RecipeUnit.fromJson(json['unit'] as String),
);

Map<String, dynamic> _$Items28ToJson(Items28 instance) => <String, dynamic>{
  'ingredient_id': instance.ingredientId,
  'min_quantity': instance.minQuantity,
  'unit': instance.unit,
};
