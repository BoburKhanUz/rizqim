// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'lines33.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Lines33 _$Lines33FromJson(Map<String, dynamic> json) => Lines33(
  ingredientId: (json['ingredient_id'] as num).toInt(),
  quantity: json['quantity'] as String,
  unit: RecipeUnit.fromJson(json['unit'] as String),
  amount: json['amount'] as String?,
);

Map<String, dynamic> _$Lines33ToJson(Lines33 instance) => <String, dynamic>{
  'ingredient_id': instance.ingredientId,
  'quantity': instance.quantity,
  'unit': instance.unit,
  'amount': instance.amount,
};
