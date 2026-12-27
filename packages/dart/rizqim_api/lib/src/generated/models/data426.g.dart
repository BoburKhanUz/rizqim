// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data426.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data426 _$Data426FromJson(Map<String, dynamic> json) => Data426(
  payment: Payment6.fromJson(json['payment'] as Map<String, dynamic>),
  bill: Bill6.fromJson(json['bill'] as Map<String, dynamic>),
  order: Order15.fromJson(json['order'] as Map<String, dynamic>),
  remainder: json['remainder'] == null
      ? null
      : Remainder.fromJson(json['remainder'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data426ToJson(Data426 instance) => <String, dynamic>{
  'payment': instance.payment,
  'bill': instance.bill,
  'order': instance.order,
  'remainder': instance.remainder,
};
