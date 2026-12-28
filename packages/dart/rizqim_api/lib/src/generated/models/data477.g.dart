// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data477.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data477 _$Data477FromJson(Map<String, dynamic> json) => Data477(
  payment: Payment10.fromJson(json['payment'] as Map<String, dynamic>),
  bill: Bill6.fromJson(json['bill'] as Map<String, dynamic>),
  order: Order15.fromJson(json['order'] as Map<String, dynamic>),
  remainder: json['remainder'] == null
      ? null
      : Remainder.fromJson(json['remainder'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data477ToJson(Data477 instance) => <String, dynamic>{
  'payment': instance.payment,
  'bill': instance.bill,
  'order': instance.order,
  'remainder': instance.remainder,
};
