// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'lines25.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Lines25 _$Lines25FromJson(Map<String, dynamic> json) => Lines25(
  ingredientId: (json['ingredient_id'] as num).toInt(),
  quantity: json['quantity'] as String,
  unit: RecipeUnit.fromJson(json['unit'] as String),
  amount: json['amount'] as String?,
);

Map<String, dynamic> _$Lines25ToJson(Lines25 instance) => <String, dynamic>{
  'ingredient_id': instance.ingredientId,
  'quantity': instance.quantity,
  'unit': instance.unit,
  'amount': instance.amount,
};
