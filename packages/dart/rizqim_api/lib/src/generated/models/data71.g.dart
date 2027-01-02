// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data71.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data71 _$Data71FromJson(Map<String, dynamic> json) => Data71(
  from: json['from'] as String,
  to: json['to'] as String,
  payMode: CourierPayMode.fromJson(json['pay_mode'] as String),
  couriers: (json['couriers'] as List<dynamic>)
      .map((e) => Couriers.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data71ToJson(Data71 instance) => <String, dynamic>{
  'from': instance.from,
  'to': instance.to,
  'pay_mode': instance.payMode,
  'couriers': instance.couriers,
};
