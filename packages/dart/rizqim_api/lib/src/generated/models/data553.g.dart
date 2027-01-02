// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data553.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data553 _$Data553FromJson(Map<String, dynamic> json) => Data553(
  payment: Payment14.fromJson(json['payment'] as Map<String, dynamic>),
  refund: Refund.fromJson(json['refund'] as String?),
  order: Order20.fromJson(json['order'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data553ToJson(Data553 instance) => <String, dynamic>{
  'payment': instance.payment,
  'refund': instance.refund,
  'order': instance.order,
};
