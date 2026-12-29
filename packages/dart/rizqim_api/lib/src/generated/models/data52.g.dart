// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data52.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data52 _$Data52FromJson(Map<String, dynamic> json) => Data52(
  from: json['from'] as String,
  to: json['to'] as String,
  payMode: CourierPayMode.fromJson(json['pay_mode'] as String),
  couriers: (json['couriers'] as List<dynamic>)
      .map((e) => Couriers.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data52ToJson(Data52 instance) => <String, dynamic>{
  'from': instance.from,
  'to': instance.to,
  'pay_mode': instance.payMode,
  'couriers': instance.couriers,
};
