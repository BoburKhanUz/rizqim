// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data437.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data437 _$Data437FromJson(Map<String, dynamic> json) => Data437(
  payment: Payment6.fromJson(json['payment'] as Map<String, dynamic>),
  bill: Bill6.fromJson(json['bill'] as Map<String, dynamic>),
  order: Order15.fromJson(json['order'] as Map<String, dynamic>),
  remainder: json['remainder'] == null
      ? null
      : Remainder.fromJson(json['remainder'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data437ToJson(Data437 instance) => <String, dynamic>{
  'payment': instance.payment,
  'bill': instance.bill,
  'order': instance.order,
  'remainder': instance.remainder,
};
