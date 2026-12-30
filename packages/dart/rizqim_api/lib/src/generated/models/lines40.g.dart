// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'lines40.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Lines40 _$Lines40FromJson(Map<String, dynamic> json) => Lines40(
  type: json['type'] as String,
  label: json['label'] as String,
  quantity: (json['quantity'] as num).toInt(),
  unitPrice: json['unit_price'] as num,
  amount: json['amount'] as num,
);

Map<String, dynamic> _$Lines40ToJson(Lines40 instance) => <String, dynamic>{
  'type': instance.type,
  'label': instance.label,
  'quantity': instance.quantity,
  'unit_price': instance.unitPrice,
  'amount': instance.amount,
};
