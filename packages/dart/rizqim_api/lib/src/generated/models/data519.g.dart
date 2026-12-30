// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data519.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data519 _$Data519FromJson(Map<String, dynamic> json) => Data519(
  payment: Payment14.fromJson(json['payment'] as Map<String, dynamic>),
  refund: Refund.fromJson(json['refund'] as String?),
  order: Order20.fromJson(json['order'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data519ToJson(Data519 instance) => <String, dynamic>{
  'payment': instance.payment,
  'refund': instance.refund,
  'order': instance.order,
};
