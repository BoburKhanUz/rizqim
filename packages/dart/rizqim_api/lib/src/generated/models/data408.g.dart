// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data408.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data408 _$Data408FromJson(Map<String, dynamic> json) => Data408(
  booking: Booking4.fromJson(json['booking'] as Map<String, dynamic>),
  payment: Payment7.fromJson(json['payment'] as Map<String, dynamic>),
  fiscal: Fiscal34.fromJson(json['fiscal'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data408ToJson(Data408 instance) => <String, dynamic>{
  'booking': instance.booking,
  'payment': instance.payment,
  'fiscal': instance.fiscal,
};
