// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data427.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data427 _$Data427FromJson(Map<String, dynamic> json) => Data427(
  payment: Payment7.fromJson(json['payment'] as Map<String, dynamic>),
  refund: Refund.fromJson(json['refund'] as Map<String, dynamic>),
  order: Order16.fromJson(json['order'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data427ToJson(Data427 instance) => <String, dynamic>{
  'payment': instance.payment,
  'refund': instance.refund,
  'order': instance.order,
};
