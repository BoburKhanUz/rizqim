// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data499.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data499 _$Data499FromJson(Map<String, dynamic> json) => Data499(
  payment: Payment11.fromJson(json['payment'] as Map<String, dynamic>),
  refund: Refund.fromJson(json['refund'] as String?),
  order: Order19.fromJson(json['order'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data499ToJson(Data499 instance) => <String, dynamic>{
  'payment': instance.payment,
  'refund': instance.refund,
  'order': instance.order,
};
