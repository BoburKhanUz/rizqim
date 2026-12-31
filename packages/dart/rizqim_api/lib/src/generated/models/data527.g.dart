// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data527.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data527 _$Data527FromJson(Map<String, dynamic> json) => Data527(
  payment: Payment14.fromJson(json['payment'] as Map<String, dynamic>),
  refund: Refund.fromJson(json['refund'] as String?),
  order: Order20.fromJson(json['order'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data527ToJson(Data527 instance) => <String, dynamic>{
  'payment': instance.payment,
  'refund': instance.refund,
  'order': instance.order,
};
