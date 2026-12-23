// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'lines36.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Lines36 _$Lines36FromJson(Map<String, dynamic> json) => Lines36(
  ingredientId: (json['ingredient_id'] as num).toInt(),
  quantity: json['quantity'] as String,
  unit: RecipeUnit.fromJson(json['unit'] as String),
);

Map<String, dynamic> _$Lines36ToJson(Lines36 instance) => <String, dynamic>{
  'ingredient_id': instance.ingredientId,
  'quantity': instance.quantity,
  'unit': instance.unit,
};
