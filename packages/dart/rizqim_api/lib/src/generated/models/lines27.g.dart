// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'lines27.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Lines27 _$Lines27FromJson(Map<String, dynamic> json) => Lines27(
  ingredientId: (json['ingredient_id'] as num).toInt(),
  quantity: json['quantity'] as String?,
  unit: json['unit'] == null
      ? null
      : RecipeUnit.fromJson(json['unit'] as String),
);

Map<String, dynamic> _$Lines27ToJson(Lines27 instance) => <String, dynamic>{
  'ingredient_id': instance.ingredientId,
  'quantity': instance.quantity,
  'unit': instance.unit,
};
