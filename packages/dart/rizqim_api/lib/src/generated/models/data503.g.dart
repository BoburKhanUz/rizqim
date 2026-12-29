// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data503.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data503 _$Data503FromJson(Map<String, dynamic> json) => Data503(
  payment: Payment11.fromJson(json['payment'] as Map<String, dynamic>),
  refund: Refund.fromJson(json['refund'] as String?),
  order: Order19.fromJson(json['order'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data503ToJson(Data503 instance) => <String, dynamic>{
  'payment': instance.payment,
  'refund': instance.refund,
  'order': instance.order,
};
