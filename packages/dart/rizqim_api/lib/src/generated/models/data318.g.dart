// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data318.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data318 _$Data318FromJson(Map<String, dynamic> json) => Data318(
  booking: Booking2.fromJson(json['booking'] as Map<String, dynamic>),
  payment: Payment.fromJson(json['payment'] as Map<String, dynamic>),
  fiscal: Fiscal29.fromJson(json['fiscal'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data318ToJson(Data318 instance) => <String, dynamic>{
  'booking': instance.booking,
  'payment': instance.payment,
  'fiscal': instance.fiscal,
};
