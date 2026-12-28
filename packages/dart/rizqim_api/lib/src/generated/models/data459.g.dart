// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data459.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data459 _$Data459FromJson(Map<String, dynamic> json) => Data459(
  payment: Payment10.fromJson(json['payment'] as Map<String, dynamic>),
  bill: Bill6.fromJson(json['bill'] as Map<String, dynamic>),
  order: Order15.fromJson(json['order'] as Map<String, dynamic>),
  remainder: json['remainder'] == null
      ? null
      : Remainder.fromJson(json['remainder'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data459ToJson(Data459 instance) => <String, dynamic>{
  'payment': instance.payment,
  'bill': instance.bill,
  'order': instance.order,
  'remainder': instance.remainder,
};
