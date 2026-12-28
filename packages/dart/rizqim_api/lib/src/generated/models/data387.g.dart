// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data387.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data387 _$Data387FromJson(Map<String, dynamic> json) => Data387(
  booking: Booking4.fromJson(json['booking'] as Map<String, dynamic>),
  payment: Payment7.fromJson(json['payment'] as Map<String, dynamic>),
  fiscal: Fiscal31.fromJson(json['fiscal'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data387ToJson(Data387 instance) => <String, dynamic>{
  'booking': instance.booking,
  'payment': instance.payment,
  'fiscal': instance.fiscal,
};
