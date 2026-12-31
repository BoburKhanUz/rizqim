// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data535.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data535 _$Data535FromJson(Map<String, dynamic> json) => Data535(
  payment: Payment14.fromJson(json['payment'] as Map<String, dynamic>),
  refund: Refund.fromJson(json['refund'] as String?),
  order: Order20.fromJson(json['order'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data535ToJson(Data535 instance) => <String, dynamic>{
  'payment': instance.payment,
  'refund': instance.refund,
  'order': instance.order,
};
