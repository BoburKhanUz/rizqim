// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'late_value2.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

LateValue2 _$LateValue2FromJson(Map<String, dynamic> json) => LateValue2(
  count: (json['count'] as num).toInt(),
  amount: json['amount'] as String,
  items: (json['items'] as List<dynamic>?)
      ?.map((e) => Items80.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$LateValue2ToJson(LateValue2 instance) =>
    <String, dynamic>{
      'count': instance.count,
      'amount': instance.amount,
      'items': instance.items,
    };
