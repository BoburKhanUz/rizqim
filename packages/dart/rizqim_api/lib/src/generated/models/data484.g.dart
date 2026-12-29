// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data484.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data484 _$Data484FromJson(Map<String, dynamic> json) => Data484(
  payment: Payment10.fromJson(json['payment'] as Map<String, dynamic>),
  bill: Bill6.fromJson(json['bill'] as Map<String, dynamic>),
  order: Order15.fromJson(json['order'] as Map<String, dynamic>),
  remainder: json['remainder'] == null
      ? null
      : Remainder.fromJson(json['remainder'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data484ToJson(Data484 instance) => <String, dynamic>{
  'payment': instance.payment,
  'bill': instance.bill,
  'order': instance.order,
  'remainder': instance.remainder,
};
