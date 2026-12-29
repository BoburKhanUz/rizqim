// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data498.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data498 _$Data498FromJson(Map<String, dynamic> json) => Data498(
  payment: Payment10.fromJson(json['payment'] as Map<String, dynamic>),
  bill: Bill6.fromJson(json['bill'] as Map<String, dynamic>),
  order: Order18.fromJson(json['order'] as Map<String, dynamic>),
  remainder: json['remainder'] == null
      ? null
      : Remainder.fromJson(json['remainder'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data498ToJson(Data498 instance) => <String, dynamic>{
  'payment': instance.payment,
  'bill': instance.bill,
  'order': instance.order,
  'remainder': instance.remainder,
};
