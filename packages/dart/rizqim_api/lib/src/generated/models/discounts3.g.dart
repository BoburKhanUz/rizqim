// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'discounts3.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Discounts3 _$Discounts3FromJson(Map<String, dynamic> json) => Discounts3(
  count: (json['count'] as num).toInt(),
  amount: json['amount'] as String,
  offline: json['offline'] == null
      ? null
      : Offline34.fromJson(json['offline'] as Map<String, dynamic>),
  complimentary: json['complimentary'] == null
      ? null
      : Complimentary3.fromJson(json['complimentary'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Discounts3ToJson(Discounts3 instance) =>
    <String, dynamic>{
      'count': instance.count,
      'amount': instance.amount,
      'offline': instance.offline,
      'complimentary': instance.complimentary,
    };
