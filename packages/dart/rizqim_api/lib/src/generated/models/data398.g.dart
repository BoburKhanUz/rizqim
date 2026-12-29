// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data398.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data398 _$Data398FromJson(Map<String, dynamic> json) => Data398(
  booking: Booking2.fromJson(json['booking'] as Map<String, dynamic>),
  payment: Payment5.fromJson(json['payment'] as Map<String, dynamic>),
  fiscal: Fiscal29.fromJson(json['fiscal'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data398ToJson(Data398 instance) => <String, dynamic>{
  'booking': instance.booking,
  'payment': instance.payment,
  'fiscal': instance.fiscal,
};
