// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data485.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data485 _$Data485FromJson(Map<String, dynamic> json) => Data485(
  payment: Payment11.fromJson(json['payment'] as Map<String, dynamic>),
  refund: Refund.fromJson(json['refund'] as String?),
  order: Order16.fromJson(json['order'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data485ToJson(Data485 instance) => <String, dynamic>{
  'payment': instance.payment,
  'refund': instance.refund,
  'order': instance.order,
};
