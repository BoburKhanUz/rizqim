// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data416.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data416 _$Data416FromJson(Map<String, dynamic> json) => Data416(
  booking: Booking3.fromJson(json['booking'] as Map<String, dynamic>),
  payment: Payment9.fromJson(json['payment'] as Map<String, dynamic>),
  fiscal: Fiscal33.fromJson(json['fiscal'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data416ToJson(Data416 instance) => <String, dynamic>{
  'booking': instance.booking,
  'payment': instance.payment,
  'fiscal': instance.fiscal,
};
