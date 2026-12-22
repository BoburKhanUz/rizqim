// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data312.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data312 _$Data312FromJson(Map<String, dynamic> json) => Data312(
  booking: Booking3.fromJson(json['booking'] as Map<String, dynamic>),
  payment: Payment2.fromJson(json['payment'] as Map<String, dynamic>),
  fiscal: Fiscal30.fromJson(json['fiscal'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data312ToJson(Data312 instance) => <String, dynamic>{
  'booking': instance.booking,
  'payment': instance.payment,
  'fiscal': instance.fiscal,
};
