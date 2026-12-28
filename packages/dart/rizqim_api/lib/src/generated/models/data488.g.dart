// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data488.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data488 _$Data488FromJson(Map<String, dynamic> json) => Data488(
  payment: Payment11.fromJson(json['payment'] as Map<String, dynamic>),
  refund: Refund.fromJson(json['refund'] as String?),
  order: Order16.fromJson(json['order'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data488ToJson(Data488 instance) => <String, dynamic>{
  'payment': instance.payment,
  'refund': instance.refund,
  'order': instance.order,
};
