// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'late_payments5.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

LatePayments5 _$LatePayments5FromJson(Map<String, dynamic> json) =>
    LatePayments5(
      count: (json['count'] as num).toInt(),
      amount: json['amount'] as String,
      cash: json['cash'] as String,
      tips: json['tips'] as String?,
    );

Map<String, dynamic> _$LatePayments5ToJson(LatePayments5 instance) =>
    <String, dynamic>{
      'count': instance.count,
      'amount': instance.amount,
      'cash': instance.cash,
      'tips': instance.tips,
    };
