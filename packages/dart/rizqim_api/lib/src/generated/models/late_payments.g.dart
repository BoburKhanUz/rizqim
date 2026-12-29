// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'late_payments.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

LatePayments _$LatePaymentsFromJson(Map<String, dynamic> json) => LatePayments(
  count: (json['count'] as num).toInt(),
  amount: json['amount'] as String,
  cash: json['cash'] as String,
  tips: json['tips'] as String?,
);

Map<String, dynamic> _$LatePaymentsToJson(LatePayments instance) =>
    <String, dynamic>{
      'count': instance.count,
      'amount': instance.amount,
      'cash': instance.cash,
      'tips': instance.tips,
    };
