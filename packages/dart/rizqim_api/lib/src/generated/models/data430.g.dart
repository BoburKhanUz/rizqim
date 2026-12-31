// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data430.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data430 _$Data430FromJson(Map<String, dynamic> json) => Data430(
  booking: Booking2.fromJson(json['booking'] as Map<String, dynamic>),
  payment: Payment8.fromJson(json['payment'] as Map<String, dynamic>),
  fiscal: Fiscal32.fromJson(json['fiscal'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data430ToJson(Data430 instance) => <String, dynamic>{
  'booking': instance.booking,
  'payment': instance.payment,
  'fiscal': instance.fiscal,
};
