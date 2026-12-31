// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'lines45.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Lines45 _$Lines45FromJson(Map<String, dynamic> json) => Lines45(
  ingredientId: (json['ingredient_id'] as num).toInt(),
  quantity: json['quantity'] as String,
  unit: RecipeUnit.fromJson(json['unit'] as String),
);

Map<String, dynamic> _$Lines45ToJson(Lines45 instance) => <String, dynamic>{
  'ingredient_id': instance.ingredientId,
  'quantity': instance.quantity,
  'unit': instance.unit,
};
