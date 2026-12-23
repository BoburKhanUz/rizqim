// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'lines38.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Lines38 _$Lines38FromJson(Map<String, dynamic> json) => Lines38(
  type: json['type'] as String,
  label: json['label'] as String,
  quantity: (json['quantity'] as num).toInt(),
  unitPrice: json['unit_price'] as num,
  amount: json['amount'] as num,
);

Map<String, dynamic> _$Lines38ToJson(Lines38 instance) => <String, dynamic>{
  'type': instance.type,
  'label': instance.label,
  'quantity': instance.quantity,
  'unit_price': instance.unitPrice,
  'amount': instance.amount,
};
