// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'late_payments6.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

LatePayments6 _$LatePayments6FromJson(Map<String, dynamic> json) =>
    LatePayments6(
      count: (json['count'] as num).toInt(),
      amount: json['amount'] as String,
      cash: json['cash'] as String,
      tips: json['tips'] as String?,
    );

Map<String, dynamic> _$LatePayments6ToJson(LatePayments6 instance) =>
    <String, dynamic>{
      'count': instance.count,
      'amount': instance.amount,
      'cash': instance.cash,
      'tips': instance.tips,
    };
