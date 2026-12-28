// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data486.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data486 _$Data486FromJson(Map<String, dynamic> json) => Data486(
  payment: Payment11.fromJson(json['payment'] as Map<String, dynamic>),
  refund: Refund.fromJson(json['refund'] as String?),
  order: Order16.fromJson(json['order'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data486ToJson(Data486 instance) => <String, dynamic>{
  'payment': instance.payment,
  'refund': instance.refund,
  'order': instance.order,
};
