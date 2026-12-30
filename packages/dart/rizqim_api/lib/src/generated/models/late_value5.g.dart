// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'late_value5.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

LateValue5 _$LateValue5FromJson(Map<String, dynamic> json) => LateValue5(
  count: (json['count'] as num).toInt(),
  amount: json['amount'] as String,
  items: (json['items'] as List<dynamic>?)
      ?.map((e) => Items86.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$LateValue5ToJson(LateValue5 instance) =>
    <String, dynamic>{
      'count': instance.count,
      'amount': instance.amount,
      'items': instance.items,
    };
