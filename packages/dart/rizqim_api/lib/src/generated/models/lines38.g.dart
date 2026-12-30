// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'lines38.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Lines38 _$Lines38FromJson(Map<String, dynamic> json) => Lines38(
  ingredientId: (json['ingredient_id'] as num).toInt(),
  quantity: json['quantity'] as String,
  unit: RecipeUnit.fromJson(json['unit'] as String),
);

Map<String, dynamic> _$Lines38ToJson(Lines38 instance) => <String, dynamic>{
  'ingredient_id': instance.ingredientId,
  'quantity': instance.quantity,
  'unit': instance.unit,
};
