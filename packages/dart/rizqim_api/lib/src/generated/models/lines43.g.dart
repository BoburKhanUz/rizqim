// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'lines43.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Lines43 _$Lines43FromJson(Map<String, dynamic> json) => Lines43(
  ingredientId: (json['ingredient_id'] as num).toInt(),
  name: json['name'] as String?,
  baseUnit: json['base_unit'] as String?,
  quantity: json['quantity'] as String,
  amount: json['amount'] as String?,
);

Map<String, dynamic> _$Lines43ToJson(Lines43 instance) => <String, dynamic>{
  'ingredient_id': instance.ingredientId,
  'name': instance.name,
  'base_unit': instance.baseUnit,
  'quantity': instance.quantity,
  'amount': instance.amount,
};
