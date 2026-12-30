// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data405.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data405 _$Data405FromJson(Map<String, dynamic> json) => Data405(
  booking: Booking2.fromJson(json['booking'] as Map<String, dynamic>),
  payment: Payment5.fromJson(json['payment'] as Map<String, dynamic>),
  fiscal: Fiscal32.fromJson(json['fiscal'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data405ToJson(Data405 instance) => <String, dynamic>{
  'booking': instance.booking,
  'payment': instance.payment,
  'fiscal': instance.fiscal,
};
