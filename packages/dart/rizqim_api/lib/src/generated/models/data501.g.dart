// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data501.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data501 _$Data501FromJson(Map<String, dynamic> json) => Data501(
  payment: Payment11.fromJson(json['payment'] as Map<String, dynamic>),
  refund: Refund.fromJson(json['refund'] as String?),
  order: Order19.fromJson(json['order'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data501ToJson(Data501 instance) => <String, dynamic>{
  'payment': instance.payment,
  'refund': instance.refund,
  'order': instance.order,
};
