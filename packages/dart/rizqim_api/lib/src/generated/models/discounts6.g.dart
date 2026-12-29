// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'discounts6.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Discounts6 _$Discounts6FromJson(Map<String, dynamic> json) => Discounts6(
  count: (json['count'] as num).toInt(),
  amount: json['amount'] as String,
  offline: json['offline'] == null
      ? null
      : Offline37.fromJson(json['offline'] as Map<String, dynamic>),
  complimentary: json['complimentary'] == null
      ? null
      : Complimentary6.fromJson(json['complimentary'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Discounts6ToJson(Discounts6 instance) =>
    <String, dynamic>{
      'count': instance.count,
      'amount': instance.amount,
      'offline': instance.offline,
      'complimentary': instance.complimentary,
    };
