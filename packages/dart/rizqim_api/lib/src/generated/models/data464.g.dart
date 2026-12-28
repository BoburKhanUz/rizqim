// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data464.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data464 _$Data464FromJson(Map<String, dynamic> json) => Data464(
  payment: Payment11.fromJson(json['payment'] as Map<String, dynamic>),
  refund: Refund.fromJson(json['refund'] as String?),
  order: Order16.fromJson(json['order'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data464ToJson(Data464 instance) => <String, dynamic>{
  'payment': instance.payment,
  'refund': instance.refund,
  'order': instance.order,
};
