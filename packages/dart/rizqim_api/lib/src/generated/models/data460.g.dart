// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data460.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data460 _$Data460FromJson(Map<String, dynamic> json) => Data460(
  payment: Payment11.fromJson(json['payment'] as Map<String, dynamic>),
  refund: Refund.fromJson(json['refund'] as Map<String, dynamic>),
  order: Order16.fromJson(json['order'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data460ToJson(Data460 instance) => <String, dynamic>{
  'payment': instance.payment,
  'refund': instance.refund,
  'order': instance.order,
};
