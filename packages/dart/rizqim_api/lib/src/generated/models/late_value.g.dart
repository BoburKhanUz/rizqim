// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'late_value.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

LateValue _$LateValueFromJson(Map<String, dynamic> json) => LateValue(
  count: (json['count'] as num).toInt(),
  amount: json['amount'] as String,
  items: (json['items'] as List<dynamic>)
      .map((e) => Items25.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$LateValueToJson(LateValue instance) => <String, dynamic>{
  'count': instance.count,
  'amount': instance.amount,
  'items': instance.items,
};
