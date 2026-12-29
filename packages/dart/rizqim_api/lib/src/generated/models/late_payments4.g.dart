// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'late_payments4.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

LatePayments4 _$LatePayments4FromJson(Map<String, dynamic> json) =>
    LatePayments4(
      count: (json['count'] as num).toInt(),
      amount: json['amount'] as String,
      cash: json['cash'] as String,
      tips: json['tips'] as String?,
    );

Map<String, dynamic> _$LatePayments4ToJson(LatePayments4 instance) =>
    <String, dynamic>{
      'count': instance.count,
      'amount': instance.amount,
      'cash': instance.cash,
      'tips': instance.tips,
    };
