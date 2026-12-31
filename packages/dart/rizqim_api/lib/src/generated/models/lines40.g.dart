// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'lines40.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Lines40 _$Lines40FromJson(Map<String, dynamic> json) => Lines40(
  ingredientId: (json['ingredient_id'] as num).toInt(),
  quantity: json['quantity'] as String,
  unit: RecipeUnit.fromJson(json['unit'] as String),
  amount: json['amount'] as String?,
);

Map<String, dynamic> _$Lines40ToJson(Lines40 instance) => <String, dynamic>{
  'ingredient_id': instance.ingredientId,
  'quantity': instance.quantity,
  'unit': instance.unit,
  'amount': instance.amount,
};
