// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data295.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data295 _$Data295FromJson(Map<String, dynamic> json) => Data295(
  booking: Booking4.fromJson(json['booking'] as Map<String, dynamic>),
  payment: Payment3.fromJson(json['payment'] as Map<String, dynamic>),
  fiscal: Fiscal31.fromJson(json['fiscal'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data295ToJson(Data295 instance) => <String, dynamic>{
  'booking': instance.booking,
  'payment': instance.payment,
  'fiscal': instance.fiscal,
};
