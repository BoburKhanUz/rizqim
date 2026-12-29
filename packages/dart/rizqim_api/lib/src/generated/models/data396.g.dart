// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data396.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data396 _$Data396FromJson(Map<String, dynamic> json) => Data396(
  booking: Booking4.fromJson(json['booking'] as Map<String, dynamic>),
  payment: Payment7.fromJson(json['payment'] as Map<String, dynamic>),
  fiscal: Fiscal31.fromJson(json['fiscal'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data396ToJson(Data396 instance) => <String, dynamic>{
  'booking': instance.booking,
  'payment': instance.payment,
  'fiscal': instance.fiscal,
};
