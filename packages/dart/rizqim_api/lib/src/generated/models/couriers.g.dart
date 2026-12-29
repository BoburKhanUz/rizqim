// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'couriers.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Couriers _$CouriersFromJson(Map<String, dynamic> json) => Couriers(
  courier: Courier5.fromJson(json['courier'] as Map<String, dynamic>),
  deliveries: (json['deliveries'] as num).toInt(),
  total: json['total'] as String,
  inCashAccount: json['in_cash_account'] as String,
  paid: json['paid'] as String,
  unpaid: json['unpaid'] as String,
  unpaidAll: json['unpaid_all'] as String,
);

Map<String, dynamic> _$CouriersToJson(Couriers instance) => <String, dynamic>{
  'courier': instance.courier,
  'deliveries': instance.deliveries,
  'total': instance.total,
  'in_cash_account': instance.inCashAccount,
  'paid': instance.paid,
  'unpaid': instance.unpaid,
  'unpaid_all': instance.unpaidAll,
};
