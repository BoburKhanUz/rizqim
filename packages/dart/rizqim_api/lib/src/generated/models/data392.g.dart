// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data392.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data392 _$Data392FromJson(Map<String, dynamic> json) => Data392(
  booking: Booking2.fromJson(json['booking'] as Map<String, dynamic>),
  payment: Payment5.fromJson(json['payment'] as Map<String, dynamic>),
  fiscal: Fiscal29.fromJson(json['fiscal'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data392ToJson(Data392 instance) => <String, dynamic>{
  'booking': instance.booking,
  'payment': instance.payment,
  'fiscal': instance.fiscal,
};
