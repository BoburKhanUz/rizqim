// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data319.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data319 _$Data319FromJson(Map<String, dynamic> json) => Data319(
  booking: Booking3.fromJson(json['booking'] as Map<String, dynamic>),
  payment: Payment2.fromJson(json['payment'] as Map<String, dynamic>),
  fiscal: Fiscal30.fromJson(json['fiscal'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data319ToJson(Data319 instance) => <String, dynamic>{
  'booking': instance.booking,
  'payment': instance.payment,
  'fiscal': instance.fiscal,
};
