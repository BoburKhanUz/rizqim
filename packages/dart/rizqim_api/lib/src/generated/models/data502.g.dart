// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data502.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data502 _$Data502FromJson(Map<String, dynamic> json) => Data502(
  payment: Payment11.fromJson(json['payment'] as Map<String, dynamic>),
  refund: Refund.fromJson(json['refund'] as String?),
  order: Order19.fromJson(json['order'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data502ToJson(Data502 instance) => <String, dynamic>{
  'payment': instance.payment,
  'refund': instance.refund,
  'order': instance.order,
};
