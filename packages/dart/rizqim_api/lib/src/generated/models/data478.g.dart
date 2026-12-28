// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data478.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data478 _$Data478FromJson(Map<String, dynamic> json) => Data478(
  payment: Payment11.fromJson(json['payment'] as Map<String, dynamic>),
  refund: Refund.fromJson(json['refund'] as String?),
  order: Order16.fromJson(json['order'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data478ToJson(Data478 instance) => <String, dynamic>{
  'payment': instance.payment,
  'refund': instance.refund,
  'order': instance.order,
};
