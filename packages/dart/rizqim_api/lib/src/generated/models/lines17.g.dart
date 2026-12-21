// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'lines17.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Lines17 _$Lines17FromJson(Map<String, dynamic> json) => Lines17(
  type: json['type'] as String,
  label: json['label'] as String,
  quantity: (json['quantity'] as num).toInt(),
  unitPrice: json['unit_price'] as num,
  amount: json['amount'] as num,
);

Map<String, dynamic> _$Lines17ToJson(Lines17 instance) => <String, dynamic>{
  'type': instance.type,
  'label': instance.label,
  'quantity': instance.quantity,
  'unit_price': instance.unitPrice,
  'amount': instance.amount,
};
