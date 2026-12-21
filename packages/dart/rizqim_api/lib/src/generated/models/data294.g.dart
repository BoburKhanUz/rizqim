// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data294.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data294 _$Data294FromJson(Map<String, dynamic> json) => Data294(
  booking: Booking4.fromJson(json['booking'] as Map<String, dynamic>),
  payment: Payment3.fromJson(json['payment'] as Map<String, dynamic>),
  fiscal: Fiscal31.fromJson(json['fiscal'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data294ToJson(Data294 instance) => <String, dynamic>{
  'booking': instance.booking,
  'payment': instance.payment,
  'fiscal': instance.fiscal,
};
