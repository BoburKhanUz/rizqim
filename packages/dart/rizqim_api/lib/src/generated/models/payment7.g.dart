// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'payment7.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Payment7 _$Payment7FromJson(Map<String, dynamic> json) => Payment7(
  method: json['method'] as String,
  paid: json['paid'] as bool,
  cashToCollect: json['cash_to_collect'] as String,
  total: json['total'] as String,
  deliveryFee: json['delivery_fee'] as String,
  dueAtPickup: json['due_at_pickup'] as String,
);

Map<String, dynamic> _$Payment7ToJson(Payment7 instance) => <String, dynamic>{
  'method': instance.method,
  'paid': instance.paid,
  'cash_to_collect': instance.cashToCollect,
  'total': instance.total,
  'delivery_fee': instance.deliveryFee,
  'due_at_pickup': instance.dueAtPickup,
};
