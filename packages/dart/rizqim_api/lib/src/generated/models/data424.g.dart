// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data424.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data424 _$Data424FromJson(Map<String, dynamic> json) => Data424(
  booking: Booking3.fromJson(json['booking'] as Map<String, dynamic>),
  payment: Payment9.fromJson(json['payment'] as Map<String, dynamic>),
  fiscal: Fiscal33.fromJson(json['fiscal'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data424ToJson(Data424 instance) => <String, dynamic>{
  'booking': instance.booking,
  'payment': instance.payment,
  'fiscal': instance.fiscal,
};
