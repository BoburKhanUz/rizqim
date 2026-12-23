// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'lines28.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Lines28 _$Lines28FromJson(Map<String, dynamic> json) => Lines28(
  type: json['type'] as String,
  label: json['label'] as String,
  quantity: (json['quantity'] as num).toInt(),
  unitPrice: json['unit_price'] as num,
  amount: json['amount'] as num,
);

Map<String, dynamic> _$Lines28ToJson(Lines28 instance) => <String, dynamic>{
  'type': instance.type,
  'label': instance.label,
  'quantity': instance.quantity,
  'unit_price': instance.unitPrice,
  'amount': instance.amount,
};
