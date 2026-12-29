// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'late_payments3.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

LatePayments3 _$LatePayments3FromJson(Map<String, dynamic> json) =>
    LatePayments3(
      count: (json['count'] as num).toInt(),
      amount: json['amount'] as String,
      cash: json['cash'] as String,
      tips: json['tips'] as String?,
    );

Map<String, dynamic> _$LatePayments3ToJson(LatePayments3 instance) =>
    <String, dynamic>{
      'count': instance.count,
      'amount': instance.amount,
      'cash': instance.cash,
      'tips': instance.tips,
    };
