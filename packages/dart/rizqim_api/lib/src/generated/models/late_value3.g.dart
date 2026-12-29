// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'late_value3.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

LateValue3 _$LateValue3FromJson(Map<String, dynamic> json) => LateValue3(
  count: (json['count'] as num).toInt(),
  amount: json['amount'] as String,
  items: (json['items'] as List<dynamic>?)
      ?.map((e) => Items81.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$LateValue3ToJson(LateValue3 instance) =>
    <String, dynamic>{
      'count': instance.count,
      'amount': instance.amount,
      'items': instance.items,
    };
