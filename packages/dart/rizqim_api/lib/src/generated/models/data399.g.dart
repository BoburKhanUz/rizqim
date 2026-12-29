// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data399.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data399 _$Data399FromJson(Map<String, dynamic> json) => Data399(
  booking: Booking3.fromJson(json['booking'] as Map<String, dynamic>),
  payment: Payment6.fromJson(json['payment'] as Map<String, dynamic>),
  fiscal: Fiscal30.fromJson(json['fiscal'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data399ToJson(Data399 instance) => <String, dynamic>{
  'booking': instance.booking,
  'payment': instance.payment,
  'fiscal': instance.fiscal,
};
