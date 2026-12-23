// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'ingredients6.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Ingredients6 _$Ingredients6FromJson(Map<String, dynamic> json) => Ingredients6(
  reason: json['reason'] as String,
  reasonLabel: json['reason_label'] as String,
  ingredientId: (json['ingredient_id'] as num).toInt(),
  name: json['name'] as String?,
  baseUnit: json['base_unit'] as String?,
  quantity: json['quantity'] as String,
  amount: json['amount'] as String?,
  amountPartial: json['amount_partial'] as bool?,
);

Map<String, dynamic> _$Ingredients6ToJson(Ingredients6 instance) =>
    <String, dynamic>{
      'reason': instance.reason,
      'reason_label': instance.reasonLabel,
      'ingredient_id': instance.ingredientId,
      'name': instance.name,
      'base_unit': instance.baseUnit,
      'quantity': instance.quantity,
      'amount': instance.amount,
      'amount_partial': instance.amountPartial,
    };
