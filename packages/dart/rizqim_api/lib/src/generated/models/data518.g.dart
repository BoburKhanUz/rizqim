// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data518.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data518 _$Data518FromJson(Map<String, dynamic> json) => Data518(
  payment: Payment13.fromJson(json['payment'] as Map<String, dynamic>),
  bill: Bill8.fromJson(json['bill'] as Map<String, dynamic>),
  order: Order19.fromJson(json['order'] as Map<String, dynamic>),
  remainder: json['remainder'] == null
      ? null
      : Remainder.fromJson(json['remainder'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data518ToJson(Data518 instance) => <String, dynamic>{
  'payment': instance.payment,
  'bill': instance.bill,
  'order': instance.order,
  'remainder': instance.remainder,
};
