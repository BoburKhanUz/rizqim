// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'repayments6.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Repayments6 _$Repayments6FromJson(Map<String, dynamic> json) => Repayments6(
  count: (json['count'] as num).toInt(),
  amount: json['amount'] as String,
  cash: json['cash'] as String,
);

Map<String, dynamic> _$Repayments6ToJson(Repayments6 instance) =>
    <String, dynamic>{
      'count': instance.count,
      'amount': instance.amount,
      'cash': instance.cash,
    };
