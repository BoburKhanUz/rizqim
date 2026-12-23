// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data336.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data336 _$Data336FromJson(Map<String, dynamic> json) => Data336(
  booking: Booking4.fromJson(json['booking'] as Map<String, dynamic>),
  payment: Payment3.fromJson(json['payment'] as Map<String, dynamic>),
  fiscal: Fiscal31.fromJson(json['fiscal'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data336ToJson(Data336 instance) => <String, dynamic>{
  'booking': instance.booking,
  'payment': instance.payment,
  'fiscal': instance.fiscal,
};
