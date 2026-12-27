// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'payment.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Payment _$PaymentFromJson(Map<String, dynamic> json) => Payment(
  method: json['method'] as String,
  paid: json['paid'] as bool,
  cashToCollect: json['cash_to_collect'] as String,
  total: json['total'] as String,
  deliveryFee: json['delivery_fee'] as String,
  dueAtPickup: json['due_at_pickup'] as String,
);

Map<String, dynamic> _$PaymentToJson(Payment instance) => <String, dynamic>{
  'method': instance.method,
  'paid': instance.paid,
  'cash_to_collect': instance.cashToCollect,
  'total': instance.total,
  'delivery_fee': instance.deliveryFee,
  'due_at_pickup': instance.dueAtPickup,
};
