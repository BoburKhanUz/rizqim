// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'lines46.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Lines46 _$Lines46FromJson(Map<String, dynamic> json) => Lines46(
  type: json['type'] as String,
  label: json['label'] as String,
  quantity: (json['quantity'] as num).toInt(),
  unitPrice: json['unit_price'] as num,
  amount: json['amount'] as num,
);

Map<String, dynamic> _$Lines46ToJson(Lines46 instance) => <String, dynamic>{
  'type': instance.type,
  'label': instance.label,
  'quantity': instance.quantity,
  'unit_price': instance.unitPrice,
  'amount': instance.amount,
};
