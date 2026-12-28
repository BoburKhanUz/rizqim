// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data487.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data487 _$Data487FromJson(Map<String, dynamic> json) => Data487(
  payment: Payment10.fromJson(json['payment'] as Map<String, dynamic>),
  bill: Bill6.fromJson(json['bill'] as Map<String, dynamic>),
  order: Order15.fromJson(json['order'] as Map<String, dynamic>),
  remainder: json['remainder'] == null
      ? null
      : Remainder.fromJson(json['remainder'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data487ToJson(Data487 instance) => <String, dynamic>{
  'payment': instance.payment,
  'bill': instance.bill,
  'order': instance.order,
  'remainder': instance.remainder,
};
