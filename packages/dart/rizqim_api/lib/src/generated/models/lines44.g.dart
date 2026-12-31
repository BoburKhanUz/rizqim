// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'lines44.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Lines44 _$Lines44FromJson(Map<String, dynamic> json) => Lines44(
  ingredientId: (json['ingredient_id'] as num).toInt(),
  quantity: json['quantity'] as String,
  unit: RecipeUnit.fromJson(json['unit'] as String),
);

Map<String, dynamic> _$Lines44ToJson(Lines44 instance) => <String, dynamic>{
  'ingredient_id': instance.ingredientId,
  'quantity': instance.quantity,
  'unit': instance.unit,
};
