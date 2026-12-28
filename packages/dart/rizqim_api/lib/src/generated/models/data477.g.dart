// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data477.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data477 _$Data477FromJson(Map<String, dynamic> json) => Data477(
  payment: Payment11.fromJson(json['payment'] as Map<String, dynamic>),
  refund: Refund.fromJson(json['refund'] as String?),
  order: Order16.fromJson(json['order'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data477ToJson(Data477 instance) => <String, dynamic>{
  'payment': instance.payment,
  'refund': instance.refund,
  'order': instance.order,
};
