// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data520.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data520 _$Data520FromJson(Map<String, dynamic> json) => Data520(
  payment: Payment14.fromJson(json['payment'] as Map<String, dynamic>),
  refund: Refund.fromJson(json['refund'] as String?),
  order: Order20.fromJson(json['order'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data520ToJson(Data520 instance) => <String, dynamic>{
  'payment': instance.payment,
  'refund': instance.refund,
  'order': instance.order,
};
