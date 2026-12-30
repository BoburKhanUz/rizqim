// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data506.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data506 _$Data506FromJson(Map<String, dynamic> json) => Data506(
  payment: Payment11.fromJson(json['payment'] as Map<String, dynamic>),
  refund: Refund.fromJson(json['refund'] as String?),
  order: Order20.fromJson(json['order'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data506ToJson(Data506 instance) => <String, dynamic>{
  'payment': instance.payment,
  'refund': instance.refund,
  'order': instance.order,
};
