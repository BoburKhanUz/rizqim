// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data501.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data501 _$Data501FromJson(Map<String, dynamic> json) => Data501(
  payment: Payment10.fromJson(json['payment'] as Map<String, dynamic>),
  bill: Bill7.fromJson(json['bill'] as Map<String, dynamic>),
  order: Order18.fromJson(json['order'] as Map<String, dynamic>),
  remainder: json['remainder'] == null
      ? null
      : Remainder.fromJson(json['remainder'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data501ToJson(Data501 instance) => <String, dynamic>{
  'payment': instance.payment,
  'bill': instance.bill,
  'order': instance.order,
  'remainder': instance.remainder,
};
