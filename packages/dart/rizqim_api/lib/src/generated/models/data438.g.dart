// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data438.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data438 _$Data438FromJson(Map<String, dynamic> json) => Data438(
  payment: Payment7.fromJson(json['payment'] as Map<String, dynamic>),
  refund: Refund.fromJson(json['refund'] as Map<String, dynamic>),
  order: Order16.fromJson(json['order'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data438ToJson(Data438 instance) => <String, dynamic>{
  'payment': instance.payment,
  'refund': instance.refund,
  'order': instance.order,
};
