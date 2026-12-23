// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'lines31.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Lines31 _$Lines31FromJson(Map<String, dynamic> json) => Lines31(
  ingredientId: (json['ingredient_id'] as num).toInt(),
  quantity: json['quantity'] as String,
  unit: RecipeUnit.fromJson(json['unit'] as String),
  amount: json['amount'] as String?,
);

Map<String, dynamic> _$Lines31ToJson(Lines31 instance) => <String, dynamic>{
  'ingredient_id': instance.ingredientId,
  'quantity': instance.quantity,
  'unit': instance.unit,
  'amount': instance.amount,
};
