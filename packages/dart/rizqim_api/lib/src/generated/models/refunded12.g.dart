// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'refunded12.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Refunded12 _$Refunded12FromJson(Map<String, dynamic> json) => Refunded12(
  count: (json['count'] as num).toInt(),
  amount: json['amount'] as String,
  cash: json['cash'] as String,
);

Map<String, dynamic> _$Refunded12ToJson(Refunded12 instance) =>
    <String, dynamic>{
      'count': instance.count,
      'amount': instance.amount,
      'cash': instance.cash,
    };
