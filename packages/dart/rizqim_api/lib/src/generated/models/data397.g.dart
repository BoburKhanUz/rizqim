// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data397.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data397 _$Data397FromJson(Map<String, dynamic> json) => Data397(
  booking: Booking4.fromJson(json['booking'] as Map<String, dynamic>),
  payment: Payment7.fromJson(json['payment'] as Map<String, dynamic>),
  fiscal: Fiscal31.fromJson(json['fiscal'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data397ToJson(Data397 instance) => <String, dynamic>{
  'booking': instance.booking,
  'payment': instance.payment,
  'fiscal': instance.fiscal,
};
