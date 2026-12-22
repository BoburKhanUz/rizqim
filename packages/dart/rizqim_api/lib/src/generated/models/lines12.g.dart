// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'lines12.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Lines12 _$Lines12FromJson(Map<String, dynamic> json) => Lines12(
  type: json['type'] as String,
  label: json['label'] as String,
  quantity: (json['quantity'] as num).toInt(),
  unitPrice: json['unit_price'] as num,
  amount: json['amount'] as num,
);

Map<String, dynamic> _$Lines12ToJson(Lines12 instance) => <String, dynamic>{
  'type': instance.type,
  'label': instance.label,
  'quantity': instance.quantity,
  'unit_price': instance.unitPrice,
  'amount': instance.amount,
};
