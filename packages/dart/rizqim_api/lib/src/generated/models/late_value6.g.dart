// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'late_value6.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

LateValue6 _$LateValue6FromJson(Map<String, dynamic> json) => LateValue6(
  count: (json['count'] as num).toInt(),
  amount: json['amount'] as String,
  items: (json['items'] as List<dynamic>?)
      ?.map((e) => Items98.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$LateValue6ToJson(LateValue6 instance) =>
    <String, dynamic>{
      'count': instance.count,
      'amount': instance.amount,
      'items': instance.items,
    };
