// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'payment2.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Payment2 _$Payment2FromJson(Map<String, dynamic> json) => Payment2(
  method: json['method'] as String,
  paid: json['paid'] as bool,
  cashToCollect: json['cash_to_collect'] as String,
  total: json['total'] as String,
  deliveryFee: json['delivery_fee'] as String,
  dueAtPickup: json['due_at_pickup'] as String,
);

Map<String, dynamic> _$Payment2ToJson(Payment2 instance) => <String, dynamic>{
  'method': instance.method,
  'paid': instance.paid,
  'cash_to_collect': instance.cashToCollect,
  'total': instance.total,
  'delivery_fee': instance.deliveryFee,
  'due_at_pickup': instance.dueAtPickup,
};
