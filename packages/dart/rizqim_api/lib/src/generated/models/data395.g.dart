// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data395.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data395 _$Data395FromJson(Map<String, dynamic> json) => Data395(
  booking: Booking3.fromJson(json['booking'] as Map<String, dynamic>),
  payment: Payment6.fromJson(json['payment'] as Map<String, dynamic>),
  fiscal: Fiscal30.fromJson(json['fiscal'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data395ToJson(Data395 instance) => <String, dynamic>{
  'booking': instance.booking,
  'payment': instance.payment,
  'fiscal': instance.fiscal,
};
