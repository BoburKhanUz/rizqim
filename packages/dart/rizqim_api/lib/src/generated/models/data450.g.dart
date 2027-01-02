// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data450.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data450 _$Data450FromJson(Map<String, dynamic> json) => Data450(
  booking: Booking3.fromJson(json['booking'] as Map<String, dynamic>),
  payment: Payment9.fromJson(json['payment'] as Map<String, dynamic>),
  fiscal: Fiscal33.fromJson(json['fiscal'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data450ToJson(Data450 instance) => <String, dynamic>{
  'booking': instance.booking,
  'payment': instance.payment,
  'fiscal': instance.fiscal,
};
