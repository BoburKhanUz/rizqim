// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data439.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data439 _$Data439FromJson(Map<String, dynamic> json) => Data439(
  payment: Payment7.fromJson(json['payment'] as Map<String, dynamic>),
  refund: Refund.fromJson(json['refund'] as Map<String, dynamic>),
  order: Order16.fromJson(json['order'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data439ToJson(Data439 instance) => <String, dynamic>{
  'payment': instance.payment,
  'refund': instance.refund,
  'order': instance.order,
};
