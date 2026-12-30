// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data407.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data407 _$Data407FromJson(Map<String, dynamic> json) => Data407(
  booking: Booking3.fromJson(json['booking'] as Map<String, dynamic>),
  payment: Payment6.fromJson(json['payment'] as Map<String, dynamic>),
  fiscal: Fiscal33.fromJson(json['fiscal'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data407ToJson(Data407 instance) => <String, dynamic>{
  'booking': instance.booking,
  'payment': instance.payment,
  'fiscal': instance.fiscal,
};
