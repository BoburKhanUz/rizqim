// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'by_method13.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

ByMethod13 _$ByMethod13FromJson(Map<String, dynamic> json) => ByMethod13(
  method: json['method'] as String,
  count: (json['count'] as num).toInt(),
  amount: json['amount'] as String,
);

Map<String, dynamic> _$ByMethod13ToJson(ByMethod13 instance) =>
    <String, dynamic>{
      'method': instance.method,
      'count': instance.count,
      'amount': instance.amount,
    };
