// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data534.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data534 _$Data534FromJson(Map<String, dynamic> json) => Data534(
  payment: Payment14.fromJson(json['payment'] as Map<String, dynamic>),
  refund: Refund.fromJson(json['refund'] as String?),
  order: Order20.fromJson(json['order'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data534ToJson(Data534 instance) => <String, dynamic>{
  'payment': instance.payment,
  'refund': instance.refund,
  'order': instance.order,
};
