// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data510.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data510 _$Data510FromJson(Map<String, dynamic> json) => Data510(
  payment: Payment11.fromJson(json['payment'] as Map<String, dynamic>),
  refund: Refund.fromJson(json['refund'] as String?),
  order: Order20.fromJson(json['order'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data510ToJson(Data510 instance) => <String, dynamic>{
  'payment': instance.payment,
  'refund': instance.refund,
  'order': instance.order,
};
