// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'late_value4.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

LateValue4 _$LateValue4FromJson(Map<String, dynamic> json) => LateValue4(
  count: (json['count'] as num).toInt(),
  amount: json['amount'] as String,
  items: (json['items'] as List<dynamic>?)
      ?.map((e) => Items94.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$LateValue4ToJson(LateValue4 instance) =>
    <String, dynamic>{
      'count': instance.count,
      'amount': instance.amount,
      'items': instance.items,
    };
