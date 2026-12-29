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
  withoutPay: (json['without_pay'] as num).toInt(),
  appOff: (json['app_off'] as num).toInt(),
  payments: (json['payments'] as List<dynamic>)
      .map((e) => Payments.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$CouriersToJson(Couriers instance) => <String, dynamic>{
  'courier': instance.courier,
  'deliveries': instance.deliveries,
  'total': instance.total,
  'in_cash_account': instance.inCashAccount,
  'paid': instance.paid,
  'unpaid': instance.unpaid,
  'unpaid_all': instance.unpaidAll,
  'without_pay': instance.withoutPay,
  'app_off': instance.appOff,
  'payments': instance.payments,
};
