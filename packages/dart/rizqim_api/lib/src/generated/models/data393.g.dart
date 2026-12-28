// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data393.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data393 _$Data393FromJson(Map<String, dynamic> json) => Data393(
  booking: Booking2.fromJson(json['booking'] as Map<String, dynamic>),
  payment: Payment5.fromJson(json['payment'] as Map<String, dynamic>),
  fiscal: Fiscal29.fromJson(json['fiscal'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data393ToJson(Data393 instance) => <String, dynamic>{
  'booking': instance.booking,
  'payment': instance.payment,
  'fiscal': instance.fiscal,
};
