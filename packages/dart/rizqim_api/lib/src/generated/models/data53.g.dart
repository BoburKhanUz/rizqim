// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data53.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data53 _$Data53FromJson(Map<String, dynamic> json) => Data53(
  from: json['from'] as String,
  to: json['to'] as String,
  payMode: CourierPayMode.fromJson(json['pay_mode'] as String),
  couriers: (json['couriers'] as List<dynamic>)
      .map((e) => Couriers.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data53ToJson(Data53 instance) => <String, dynamic>{
  'from': instance.from,
  'to': instance.to,
  'pay_mode': instance.payMode,
  'couriers': instance.couriers,
};
