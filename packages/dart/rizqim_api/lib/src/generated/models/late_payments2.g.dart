// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'late_payments2.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

LatePayments2 _$LatePayments2FromJson(Map<String, dynamic> json) =>
    LatePayments2(
      count: (json['count'] as num).toInt(),
      amount: json['amount'] as String,
      cash: json['cash'] as String,
      tips: json['tips'] as String?,
    );

Map<String, dynamic> _$LatePayments2ToJson(LatePayments2 instance) =>
    <String, dynamic>{
      'count': instance.count,
      'amount': instance.amount,
      'cash': instance.cash,
      'tips': instance.tips,
    };
