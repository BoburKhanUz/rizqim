// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data505.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data505 _$Data505FromJson(Map<String, dynamic> json) => Data505(
  payment: Payment10.fromJson(json['payment'] as Map<String, dynamic>),
  bill: Bill8.fromJson(json['bill'] as Map<String, dynamic>),
  order: Order19.fromJson(json['order'] as Map<String, dynamic>),
  remainder: json['remainder'] == null
      ? null
      : Remainder.fromJson(json['remainder'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data505ToJson(Data505 instance) => <String, dynamic>{
  'payment': instance.payment,
  'bill': instance.bill,
  'order': instance.order,
  'remainder': instance.remainder,
};
